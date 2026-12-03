<?php

namespace Tests\Feature;

use App\Enums\CycleResult;
use App\Enums\PackageStatus;
use App\Enums\PackageType;
use App\Enums\ScanStation;
use App\Enums\SterilizationMethod;
use App\Livewire\Cssd\ScanStation as ScanStationComponent;
use App\Livewire\Cssd\SterilizationCycles;
use App\Models\InstrumentSet;
use App\Models\Item;
use App\Models\Package;
use App\Models\Sterilizer;
use App\Models\Unit;
use App\Models\User;
use App\Notifications\PackageIssueReported;
use App\Services\PackageTransitionService;
use App\Services\PublicCodeGenerator;
use App\Services\SterilizationCycleService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use InvalidArgumentException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Tahap sterilisasi: siklus mesin, tanggal steril sebenarnya, metode per paket,
 * dan recall bila indikator siklus gagal (docs/ALUR_SISTEM.md bagian 5).
 */
class SterilizationCycleTest extends TestCase
{
    use RefreshDatabase;

    private User $cssd;

    private User $admin;

    private Unit $ibs;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->cssd = User::firstWhere('email', 'cssd1@rskemenkes.test');
        $this->admin = User::firstWhere('email', 'admin@rskemenkes.test');
        $this->ibs = Unit::firstWhere('code', 'IBS');
    }

    private function makePackage(PackageStatus $status = PackageStatus::AwaitingCycle, ?Item $item = null): Package
    {
        return Package::create([
            'public_code' => app(PublicCodeGenerator::class)->generate(),
            'package_type' => PackageType::Individual,
            'item_id' => ($item ?? Item::firstWhere('code', 'ALT-001'))->id,
            'quantity' => 1,
            'status' => $status,
            'status_changed_at' => now(),
            'origin_unit_id' => $this->ibs->id,
        ]);
    }

    private function sterilizer(SterilizationMethod $method): Sterilizer
    {
        return Sterilizer::where('method', $method)->firstOrFail();
    }

    #[Test]
    public function kedaluwarsa_dihitung_dari_tanggal_masuk_mesin_bukan_tanggal_masuk_gudang(): void
    {
        $this->travelTo(now()->startOfDay()->setTime(9, 0));
        $package = $this->makePackage();
        $cycle = app(SterilizationCycleService::class)->start($this->sterilizer(SterilizationMethod::Autoclave), $this->cssd);

        app(PackageTransitionService::class)->loadIntoCycle($package, $cycle, $this->cssd);
        $sterilizedAt = now()->copy();

        app(SterilizationCycleService::class)->finish($cycle, ['chemical_indicator_pass' => true], $this->cssd);

        // Baru tiga hari kemudian lolos cek steril & masuk gudang.
        $this->travel(3)->days();
        $transitions = app(PackageTransitionService::class);
        $transitions->transition($package->fresh(), PackageStatus::SterileCheckPending, $this->cssd);
        $transitions->transition($package->fresh(), PackageStatus::InStorage, $this->cssd);

        $package->refresh();
        $this->assertSame($cycle->id, $package->sterilization_cycle_id);
        $this->assertTrue($package->sterilized_at->equalTo($sterilizedAt));
        $this->assertTrue($package->sterilization_expired_at->equalTo($sterilizedAt->copy()->addMonths(6)));
    }

    #[Test]
    public function metode_set_diambil_dari_master_set_dan_bisa_diganti_per_paket(): void
    {
        $set = InstrumentSet::firstWhere('code', 'SET-MINOR');
        $set->update(['sterilization_method' => SterilizationMethod::Plasma]);

        $package = Package::create([
            'public_code' => app(PublicCodeGenerator::class)->generate(),
            'package_type' => PackageType::Set,
            'instrument_set_id' => $set->id,
            'quantity' => 1,
            'status' => PackageStatus::Packaging,
            'status_changed_at' => now(),
            'origin_unit_id' => $this->ibs->id,
        ]);

        $this->assertSame(SterilizationMethod::Plasma, $package->effectiveSterilizationMethod());

        app(PackageTransitionService::class)->changeSterilizationMethod($package, SterilizationMethod::Gas, $this->cssd);

        $package->refresh();
        $this->assertSame(SterilizationMethod::Gas, $package->effectiveSterilizationMethod());
        $this->assertSame('Ganti Metode Sterilisasi', $package->events()->latest('id')->first()->station_context);
    }

    #[Test]
    public function metode_tidak_bisa_diganti_setelah_masuk_mesin(): void
    {
        $package = $this->makePackage(PackageStatus::Sterilizing);

        $this->expectException(InvalidArgumentException::class);
        app(PackageTransitionService::class)->changeSterilizationMethod($package, SterilizationMethod::Gas, $this->cssd);
    }

    #[Test]
    public function paket_ditolak_masuk_siklus_dengan_metode_berbeda(): void
    {
        $package = $this->makePackage();
        $cycle = app(SterilizationCycleService::class)->start($this->sterilizer(SterilizationMethod::Plasma), $this->cssd);

        try {
            app(PackageTransitionService::class)->loadIntoCycle($package, $cycle, $this->cssd);
            $this->fail('Paket Autoclave seharusnya ditolak masuk siklus Plasma.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('tidak bisa masuk siklus', $e->getMessage());
        }

        $this->assertSame(PackageStatus::AwaitingCycle, $package->fresh()->status);
    }

    #[Test]
    public function satu_mesin_hanya_boleh_satu_siklus_berjalan(): void
    {
        $service = app(SterilizationCycleService::class);
        $autoclave = $this->sterilizer(SterilizationMethod::Autoclave);
        $service->start($autoclave, $this->cssd);

        $this->expectException(InvalidArgumentException::class);
        $service->start($autoclave, $this->cssd);
    }

    #[Test]
    public function stasiun_sterilisasi_wajib_memilih_siklus(): void
    {
        $package = $this->makePackage();

        $component = Livewire::actingAs($this->cssd)
            ->test(ScanStationComponent::class)
            ->set('station', ScanStation::Sterilizing->value)
            ->call('handleScan', $package->public_code, 'hid_scanner');

        $this->assertSame(PackageStatus::AwaitingCycle, $package->fresh()->status);

        $cycle = app(SterilizationCycleService::class)->start($this->sterilizer(SterilizationMethod::Autoclave), $this->cssd);
        $component->set('cycleId', (string) $cycle->id)
            ->call('handleScan', $package->public_code, 'hid_scanner');

        $this->assertSame(PackageStatus::Sterilizing, $package->fresh()->status);
        $this->assertSame($cycle->id, $package->fresh()->sterilization_cycle_id);
    }

    #[Test]
    public function siklus_gagal_menarik_paket_dan_memberi_tahu_unit_yang_sudah_memegangnya(): void
    {
        Notification::fake();
        $service = app(SterilizationCycleService::class);
        $transitions = app(PackageTransitionService::class);

        $cycle = $service->start($this->sterilizer(SterilizationMethod::Autoclave), $this->cssd);
        $inCssd = $this->makePackage();
        $atUnit = $this->makePackage();
        $transitions->loadIntoCycle($inCssd, $cycle, $this->cssd);
        $transitions->loadIntoCycle($atUnit, $cycle, $this->cssd);

        // Satu paket terlanjur sampai unit sebelum hasil indikator biologi keluar.
        $atUnit->refresh()->forceFill(['status' => PackageStatus::PickedUp])->save();

        $result = $service->finish($cycle, [
            'chemical_indicator_pass' => true,
            'biological_indicator_pass' => false,
        ], $this->cssd);

        $this->assertSame(CycleResult::Failed, $cycle->fresh()->result);
        $this->assertSame(1, $result['recalled']);
        $this->assertSame(PackageStatus::Packaging, $inCssd->fresh()->status);
        $this->assertNull($inCssd->fresh()->sterilization_expired_at);
        $this->assertSame([$atUnit->id], $result['outside']->pluck('id')->all());

        $unitUsers = User::where('unit_id', $this->ibs->id)->where('is_active', true)->get();
        Notification::assertSentTo($unitUsers, PackageIssueReported::class);
    }

    #[Test]
    public function paket_tidak_bisa_cek_steril_sebelum_siklusnya_selesai(): void
    {
        $package = $this->makePackage();
        $service = app(SterilizationCycleService::class);
        $transitions = app(PackageTransitionService::class);
        $cycle = $service->start($this->sterilizer(SterilizationMethod::Autoclave), $this->cssd);
        $transitions->loadIntoCycle($package, $cycle, $this->cssd);

        try {
            $transitions->transition($package->fresh(), PackageStatus::SterileCheckPending, $this->cssd);
            $this->fail('Cek steril seharusnya ditolak selama siklus berjalan.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('belum selesai', $e->getMessage());
        }

        $service->finish($cycle, ['chemical_indicator_pass' => true], $this->cssd);
        $this->assertTrue($transitions->transition($package->fresh(), PackageStatus::SterileCheckPending, $this->cssd));
    }

    #[Test]
    public function indikator_biologi_gagal_belakangan_menarik_paket_dari_gudang_dan_membuka_lagi_order(): void
    {
        $service = app(SterilizationCycleService::class);
        $transitions = app(PackageTransitionService::class);

        $order = \App\Models\DeliveryOrder::forceCreate([
            'order_number' => 'DO-TEST-0001',
            'origin_unit_id' => $this->ibs->id,
            'submitted_by_user_id' => User::firstWhere('email', 'ibs@rskemenkes.test')->id,
            'sent_at' => now(),
            'box_count' => 1,
            'status' => \App\Enums\DeliveryOrderStatus::Processing,
        ]);
        $package = $this->makePackage();
        $package->forceFill(['current_delivery_order_id' => $order->id])->save();

        $cycle = $service->start($this->sterilizer(SterilizationMethod::Autoclave), $this->cssd);
        $transitions->loadIntoCycle($package, $cycle, $this->cssd);
        $service->finish($cycle, ['chemical_indicator_pass' => true], $this->cssd);
        $transitions->transition($package->fresh(), PackageStatus::SterileCheckPending, $this->cssd);
        $transitions->transition($package->fresh(), PackageStatus::InStorage, $this->cssd);
        app(\App\Services\DeliveryOrderService::class)->syncStatus($order->fresh(), $this->cssd);
        $this->assertSame(\App\Enums\DeliveryOrderStatus::ReadyForDistribution, $order->fresh()->status);

        // Hasil BI keluar keesokan harinya: gagal.
        $this->travel(1)->days();
        $result = $service->recordBiologicalResult($cycle->fresh(), false, $this->cssd);

        $this->assertSame(1, $result['recalled']);
        $this->assertSame(CycleResult::Failed, $cycle->fresh()->result);
        $this->assertSame(PackageStatus::Packaging, $package->fresh()->status);
        $this->assertSame(\App\Enums\DeliveryOrderStatus::Processing, $order->fresh()->status);

        $this->expectException(InvalidArgumentException::class);
        $service->recordBiologicalResult($cycle->fresh(), true, $this->cssd);
    }

    #[Test]
    public function paket_kedaluwarsa_tidak_bisa_diantar_atau_dipakai(): void
    {
        $transitions = app(PackageTransitionService::class);

        $inStorage = $this->makePackage(PackageStatus::InStorage);
        $inStorage->forceFill(['sterilization_expired_at' => now()->subDay()])->save();

        $atUnit = $this->makePackage(PackageStatus::PickedUp);
        $atUnit->forceFill(['sterilization_expired_at' => now()->subDay()])->save();

        foreach ([[$inStorage, PackageStatus::ReadyForPickup], [$atUnit, PackageStatus::InUse]] as [$package, $target]) {
            try {
                $transitions->transition($package->fresh(), $target, $this->cssd);
                $this->fail("{$target->label()} seharusnya ditolak untuk paket kedaluwarsa.");
            } catch (InvalidArgumentException $e) {
                $this->assertStringContainsString('KEDALUWARSA', $e->getMessage());
            }
        }

        $this->assertSame(PackageStatus::InStorage, $inStorage->fresh()->status);
        $this->assertSame(PackageStatus::PickedUp, $atUnit->fresh()->status);
    }

    #[Test]
    public function halaman_siklus_mesin_bisa_dipakai_cssd_dan_admin(): void
    {
        $this->actingAs($this->cssd)->get('/cssd/siklus-mesin')->assertOk()->assertSee('Mulai Siklus Baru')->assertDontSee('+ Tambah Mesin');
        $this->actingAs($this->admin)->get('/cssd/siklus-mesin')->assertOk()->assertSee('+ Tambah Mesin');

        Livewire::actingAs($this->cssd)
            ->test(SterilizationCycles::class)
            ->set('sterilizerId', (string) $this->sterilizer(SterilizationMethod::Autoclave)->id)
            ->call('startCycle')
            ->assertHasNoErrors();

        $cycle = \App\Models\SterilizationCycle::running()->firstOrFail();

        Livewire::actingAs($this->cssd)
            ->test(SterilizationCycles::class)
            ->call('openFinish', $cycle->id)
            ->set('temperature', '134')
            ->set('pressure', '2.1')
            ->set('exposure', '7')
            ->set('chemicalPass', '1')
            ->call('finishCycle')
            ->assertHasNoErrors();

        $cycle->refresh();
        $this->assertSame(CycleResult::Passed, $cycle->result);
        $this->assertSame('134.0', (string) $cycle->temperature_c);
    }
}
