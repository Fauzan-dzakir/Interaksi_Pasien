<?php

namespace Tests\Feature;

use App\Enums\DeliveryMethod;
use App\Enums\DeliveryOrderStatus;
use App\Enums\PackageStatus;
use App\Enums\ScanStation;
use App\Enums\UserRole;
use App\Livewire\Cssd\OrderIntake;
use App\Livewire\Cssd\ScanStation as ScanStationComponent;
use App\Livewire\Unit\OrderCreate;
use App\Livewire\Unit\PickupInbox;
use App\Models\DeliveryOrder;
use App\Models\InstrumentSet;
use App\Models\Item;
use App\Models\Package;
use App\Models\Pickup;
use App\Models\Unit;
use App\Models\User;
use App\Notifications\IntakeRecorded;
use App\Notifications\ItemsReadyForPickup;
use App\Services\PickupService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Menelusuri satu siklus penuh persis seperti di lapangan:
 * unit kirim -> CSSD data -> cuci -> keringkan -> cek bersih -> kemas ->
 * sterilisasi -> cek label -> gudang -> serah terima -> unit konfirmasi -> dipakai.
 */
class FullCycleTest extends TestCase
{
    use RefreshDatabase;

    private User $nakes;

    private User $cssd;

    private Unit $ibs;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->nakes = User::firstWhere('email', 'ibs@rskemenkes.test');
        $this->cssd = User::firstWhere('email', 'cssd1@rskemenkes.test');
        $this->ibs = Unit::firstWhere('code', 'IBS');
    }

    #[Test]
    public function siklus_penuh_dari_order_sampai_alat_kembali_dipakai_unit(): void
    {
        Notification::fake();
        Storage::fake('public');

        $setMinor = InstrumentSet::firstWhere('code', 'SET-MINOR');
        $gunting = Item::firstWhere('code', 'ALT-002');

        // --- 1b: order PERTAMA unit IBS — belum punya paket di sistem, jadi
        //     deklarasi dari katalog. IBS selalu dijemput CSSD. ---
        Livewire::actingAs($this->nakes)
            ->test(OrderCreate::class)
            ->set('handover_method', 'unit_delivery') // harus diabaikan: IBS selalu dijemput
            ->set('sent_at', now()->format('Y-m-d\TH:i'))
            ->set('box_count', 3)
            ->set('pickup_location_id', 'other')
            ->set('new_location_name', 'OK 3 Gedung A')
            ->set('photos', [UploadedFile::fake()->image('kondisi.jpg')])
            ->set('catalogLines.0.instrument_set_id', (string) $setMinor->id)
            ->set('catalogLines.0.quantity', 2)
            ->call('save')
            ->assertHasNoErrors();

        $order = DeliveryOrder::firstWhere('origin_unit_id', $this->ibs->id);

        $this->assertNotNull($order);
        $this->assertSame(DeliveryOrderStatus::PendingCssdIntake, $order->status);
        $this->assertTrue($order->isPickedUpByCssd(), 'Order IBS selalu dijemput CSSD.');
        $this->assertSame('Menunggu Dijemput CSSD', $order->statusLabel());
        $this->assertSame('OK 3 Gedung A', $order->pickup_location);
        $this->assertSame(2, $order->declaredItems()->first()->quantity);
        $this->assertStringStartsWith('DO-', $order->order_number);
        $this->assertFalse($order->detailVisibleToUnit(), 'Rincian belum boleh terlihat sebelum CSSD mendata.');

        // --- 1c: CSSD mendata isi kiriman (Per Set + Per Barang) ---
        Livewire::actingAs($this->cssd)
            ->test(OrderIntake::class, ['order' => $order])
            ->set('lines', [
                ['line_type' => 'set', 'instrument_set_id' => (string) $setMinor->id, 'item_id' => '', 'quantity' => 2, 'notes' => ''],
                ['line_type' => 'individual', 'instrument_set_id' => '', 'item_id' => (string) $gunting->id, 'quantity' => 5, 'notes' => 'gagang aus'],
            ])
            ->call('save')
            ->assertHasNoErrors();

        $order->refresh();

        $this->assertSame(DeliveryOrderStatus::IntakeRecorded, $order->status);
        $this->assertTrue($order->detailVisibleToUnit(), 'Rincian harus terbuka setelah pendataan.');
        $this->assertSame($this->cssd->id, $order->intake_recorded_by_user_id);

        Notification::assertSentTo($this->nakes, IntakeRecorded::class);

        // Tiap unit fisik jadi 1 paket: 2 set -> 2 paket, 5 gunting -> 5 paket.
        $packages = $order->packages()->orderBy('id')->get();
        $this->assertCount(7, $packages);
        $this->assertSame(2, $packages->where('package_type.value', 'set')->count());
        $this->assertSame(5, $packages->where('package_type.value', 'individual')->count());

        foreach ($packages as $package) {
            $this->assertSame(PackageStatus::ReturnedDirty, $package->status);
            $this->assertMatchesRegularExpression('/^CSSD-[A-Z2-9]{8}$/', $package->public_code);
            $this->assertSame(1, $package->events()->count(), 'Pembuatan paket harus meninggalkan jejak audit.');
        }

        // --- 1d: scan tiap tahap di stasiun CSSD ---
        $stations = [
            [ScanStation::Washing, PackageStatus::DirtyZoneWashing],
            [ScanStation::Drying, PackageStatus::DirtyZoneDrying],
            [ScanStation::CleanlinessCheck, PackageStatus::CleanlinessCheckPending],
            [ScanStation::CleanlinessPass, PackageStatus::CleanPendingPack],
            [ScanStation::Packaging, PackageStatus::Packaging],
            [ScanStation::Sterilizing, PackageStatus::Sterilizing],
            [ScanStation::SterileCheck, PackageStatus::SterileCheckPending],
            [ScanStation::StoragePass, PackageStatus::InStorage],
        ];

        $cycles = $this->startCyclesPerMethod($this->cssd);

        foreach ($stations as [$station, $expected]) {
            $component = Livewire::actingAs($this->cssd)
                ->test(ScanStationComponent::class)
                ->set('station', $station->value);

            foreach ($packages as $package) {
                // Stasiun Sterilisasi: paket masuk siklus mesin dengan metode yang cocok.
                $component->set('cycleId', (string) $cycles[$package->fresh()->effectiveSterilizationMethod()->value]);
                $component->call('handleScan', $package->public_code, 'hid_scanner');
            }

            if ($station === ScanStation::Sterilizing) {
                $this->finishRunningCycles($this->cssd);
            }

            foreach ($packages as $package) {
                $this->assertSame(
                    $expected,
                    $package->fresh()->status,
                    "Setelah stasiun {$station->label()} status seharusnya {$expected->label()}."
                );
            }
        }

        // Semua paket sudah lewat zona kotor & bersih -> pekerjaan CSSD tuntas.
        $this->assertSame(DeliveryOrderStatus::ReadyForDistribution, $order->fresh()->status);

        // --- 1e: CSSD menyerahkan, unit mengonfirmasi ---
        $pickup = app(PickupService::class)->dispatch(
            staff: $this->cssd,
            unitId: $this->ibs->id,
            packageIds: $packages->pluck('id')->all(),
            method: DeliveryMethod::DirectDelivery,
            receiverName: 'Ns. Rina',
        );

        Notification::assertSentTo($this->nakes, ItemsReadyForPickup::class);

        foreach ($packages as $package) {
            $this->assertSame(PackageStatus::ReadyForPickup, $package->fresh()->status);
        }

        Livewire::actingAs($this->nakes)
            ->test(PickupInbox::class)
            ->call('confirm', $pickup->id);

        $pickup->refresh();
        $this->assertNotNull($pickup->confirmed_at);
        $this->assertSame($this->nakes->id, $pickup->confirmed_by_user_id);

        foreach ($packages as $package) {
            $this->assertSame(PackageStatus::PickedUp, $package->fresh()->status);
        }

        // Seluruh alat sudah kembali ke unit -> order selesai.
        $this->assertSame(DeliveryOrderStatus::Completed, $order->fresh()->status);

        // --- unit menandai alat mulai dipakai ---
        $first = $packages->first();

        Livewire::actingAs($this->nakes)
            ->test(PickupInbox::class)
            ->set('code', $first->public_code)
            ->call('markInUse');

        $this->assertSame(PackageStatus::InUse, $first->fresh()->status);

        // --- jejak audit lengkap sejak awal ---
        // 1 pembuatan + 8 stasiun CSSD + siap diambil + diterima unit + dipakai.
        $events = $first->fresh()->events;
        $this->assertSame(12, $events->count(), 'Setiap perpindahan harus tercatat.');
        $this->assertNull($events->first()->from_status, 'Jejak pertama adalah pembuatan paket.');
        $this->assertSame(PackageStatus::InUse, $events->last()->to_status);

        foreach ($events as $event) {
            $this->assertNotNull($event->actor_user_id, 'Setiap jejak wajib punya pelaku.');
            $this->assertNotNull($event->occurred_at, 'Setiap jejak wajib punya waktu.');
        }

        // --- siklus berikutnya: paket yang dipakai dikirim balik lewat order baru ---
        Livewire::actingAs($this->nakes)
            ->test(OrderCreate::class)
            ->set('pickup_location_id', 'other')
            ->set('new_location_name', 'OK 3 Gedung A')
            ->set('photos', [UploadedFile::fake()->image('kondisi2.jpg')])
            ->set('catalogLines.0.instrument_set_id', (string) $first->instrument_set_id)
            ->call('save')
            ->assertHasNoErrors();

        $second = DeliveryOrder::where('origin_unit_id', $this->ibs->id)->latest('id')->first();
        $this->assertTrue($second->declaredPackages->contains($first));

        Livewire::actingAs($this->cssd)
            ->test(OrderIntake::class, ['order' => $second])
            ->call('prefillFromDeclaration')
            ->assertSet('lines.0.instrument_set_id', (string) $first->instrument_set_id)
            ->call('save')
            ->assertHasNoErrors();

        // Paket lama ditutup — tidak tertahan "Sedang Dipakai" selamanya.
        $this->assertSame(PackageStatus::Returned, $first->fresh()->status);
        $this->assertSame(1, $second->fresh()->packages()->count(), 'Alat yang dikirim balik jadi paket baru.');
        $this->assertNotSame($first->public_code, $second->fresh()->packages()->first()->public_code);
    }

    #[Test]
    public function scan_terima_mengonfirmasi_serah_terima_dan_menyelesaikan_order(): void
    {
        Notification::fake();

        $order = DeliveryOrder::create([
            'order_number' => 'DO-TEST-0002',
            'origin_unit_id' => $this->ibs->id,
            'submitted_by_user_id' => $this->nakes->id,
            'sent_at' => now(),
            'box_count' => 1,
            'status' => DeliveryOrderStatus::ReadyForDistribution,
        ]);

        $packages = collect([
            $this->makePackageAt(PackageStatus::InStorage),
            $this->makePackageAt(PackageStatus::InStorage),
        ])->each(fn (Package $p) => $p->update(['current_delivery_order_id' => $order->id]));

        $pickup = app(PickupService::class)->dispatch(
            staff: $this->cssd,
            unitId: $this->ibs->id,
            packageIds: $packages->pluck('id')->all(),
            method: DeliveryMethod::DirectDelivery,
        );

        $scan = Livewire::actingAs($this->nakes)->test(\App\Livewire\Unit\ReceiptScan::class);

        $scan->set('code', $packages[0]->public_code)->call('scan')->assertSet('feedbackType', 'success');
        $this->assertNull($pickup->fresh()->confirmed_at, 'Belum semua paket discan.');

        $scan->set('code', $packages[1]->public_code)->call('scan')->assertSet('feedbackType', 'success');

        $this->assertNotNull($pickup->fresh()->confirmed_at, 'Semua paket discan -> serah terima terkonfirmasi.');
        $this->assertSame($this->nakes->id, $pickup->fresh()->confirmed_by_user_id);
        $this->assertSame(DeliveryOrderStatus::Completed, $order->fresh()->status);
    }

    #[Test]
    public function unit_yang_mengantar_sendiri_wajib_mengisi_nama_pengantar(): void
    {
        Storage::fake('public');
        $igdNakes = User::firstWhere('email', 'igd@rskemenkes.test');

        Livewire::actingAs($igdNakes)
            ->test(OrderCreate::class)
            ->assertSet('handover_method', 'unit_delivery')
            ->set('courier_name', '')
            ->set('photos', [UploadedFile::fake()->image('a.jpg')])
            ->set('catalogLines.0.instrument_set_id', (string) InstrumentSet::first()->id)
            ->call('save')
            ->assertHasErrors('courier_name');
    }

    #[Test]
    public function order_tanpa_deklarasi_ditolak(): void
    {
        Storage::fake('public');

        Livewire::actingAs($this->nakes)
            ->test(OrderCreate::class)
            ->set('pickup_location_id', 'other')
            ->set('new_location_name', 'OK 1')
            ->set('photos', [UploadedFile::fake()->image('a.jpg')])
            ->call('save')
            ->assertHasErrors('catalogLines.0.instrument_set_id');

        $this->assertSame(0, DeliveryOrder::count());
    }

    #[Test]
    public function scan_di_tahap_yang_salah_ditolak_dan_status_tidak_berubah(): void
    {
        $package = $this->makePackageAt(PackageStatus::ReturnedDirty);

        Livewire::actingAs($this->cssd)
            ->test(ScanStationComponent::class)
            ->set('station', ScanStation::StoragePass->value)
            ->call('handleScan', $package->public_code, 'hid_scanner')
            ->assertSet('log.0.status', 'error');

        $this->assertSame(
            PackageStatus::ReturnedDirty,
            $package->fresh()->status,
            'Alat kotor tidak boleh melompat langsung ke gudang steril.'
        );
    }

    #[Test]
    public function scan_ganda_di_stasiun_yang_sama_tidak_membuat_jejak_kembar(): void
    {
        $package = $this->makePackageAt(PackageStatus::ReturnedDirty);
        $before = $package->events()->count();

        $component = Livewire::actingAs($this->cssd)
            ->test(ScanStationComponent::class)
            ->set('station', ScanStation::Washing->value);

        $component->call('handleScan', $package->public_code, 'hid_scanner');
        $component->call('handleScan', $package->public_code, 'hid_scanner');

        $this->assertSame(PackageStatus::DirtyZoneWashing, $package->fresh()->status);
        $this->assertSame($before + 1, $package->fresh()->events()->count(), 'Scan berulang tidak boleh menambah jejak.');
    }

    #[Test]
    public function kode_tidak_dikenal_dilaporkan_sebagai_kesalahan(): void
    {
        Livewire::actingAs($this->cssd)
            ->test(ScanStationComponent::class)
            ->set('station', ScanStation::Washing->value)
            ->call('handleScan', 'CSSD-TIDAKADA', 'hid_scanner')
            ->assertSet('log.0.status', 'error');
    }

    #[Test]
    public function cek_kebersihan_gagal_mengembalikan_alat_ke_pencucian(): void
    {
        $package = $this->makePackageAt(PackageStatus::CleanlinessCheckPending);

        Livewire::actingAs($this->cssd)
            ->test(ScanStationComponent::class)
            ->set('station', ScanStation::Rewash->value)
            ->call('handleScan', $package->public_code, 'hid_scanner')
            ->assertSet('log.0.status', 'success');

        $this->assertSame(PackageStatus::DirtyZoneWashing, $package->fresh()->status);
    }

    #[Test]
    public function nakes_tidak_bisa_menjalankan_stasiun_scan(): void
    {
        $this->actingAs($this->nakes)->get('/cssd/scan')->assertForbidden();
    }

    #[Test]
    public function unit_lain_tidak_bisa_melihat_order_milik_unit_berbeda(): void
    {
        $order = DeliveryOrder::create([
            'order_number' => 'DO-TEST-0001',
            'origin_unit_id' => $this->ibs->id,
            'submitted_by_user_id' => $this->nakes->id,
            'courier_name' => 'Budi',
            'sent_at' => now(),
            'box_count' => 1,
            'status' => DeliveryOrderStatus::PendingCssdIntake,
        ]);

        $igdNakes = User::firstWhere('email', 'igd@rskemenkes.test');

        $this->actingAs($igdNakes)->get("/unit/order/{$order->id}")->assertForbidden();
        $this->actingAs($this->nakes)->get("/unit/order/{$order->id}")->assertOk();
    }

    #[Test]
    public function admin_bisa_mengoreksi_status_dan_koreksinya_tercatat(): void
    {
        $package = $this->makePackageAt(PackageStatus::DirtyZoneWashing);
        $admin = User::firstWhere('role', UserRole::Admin);

        Livewire::actingAs($admin)
            ->test(\App\Livewire\Shared\PackageShow::class, ['package' => $package])
            ->set('overrideStatus', PackageStatus::Lost->value)
            ->set('overrideReason', 'Tidak ditemukan saat stok opname bulanan.')
            ->call('applyOverride')
            ->assertHasNoErrors();

        $package->refresh();
        $this->assertSame(PackageStatus::Lost, $package->status);

        $override = $package->events()->where('is_admin_override', true)->first();
        $this->assertNotNull($override, 'Koreksi admin wajib meninggalkan jejak bertanda override.');
        $this->assertSame($admin->id, $override->actor_user_id);
        $this->assertStringContainsString('stok opname', $override->note);
    }

    #[Test]
    public function koreksi_admin_tanpa_alasan_ditolak(): void
    {
        $package = $this->makePackageAt(PackageStatus::DirtyZoneWashing);
        $admin = User::firstWhere('role', UserRole::Admin);

        Livewire::actingAs($admin)
            ->test(\App\Livewire\Shared\PackageShow::class, ['package' => $package])
            ->set('overrideStatus', PackageStatus::Lost->value)
            ->set('overrideReason', '')
            ->call('applyOverride')
            ->assertHasErrors('overrideReason');

        $this->assertSame(PackageStatus::DirtyZoneWashing, $package->fresh()->status);
    }

    #[Test]
    public function jejak_audit_tidak_bisa_diubah_maupun_dihapus(): void
    {
        $package = $this->makePackageAt(PackageStatus::ReturnedDirty);
        $event = $package->events()->first();

        $this->expectException(\RuntimeException::class);
        $event->update(['note' => 'diubah diam-diam']);
    }

    private function makePackageAt(PackageStatus $status): Package
    {
        $package = Package::create([
            'public_code' => app(\App\Services\PublicCodeGenerator::class)->generate(),
            'package_type' => \App\Enums\PackageType::Set,
            'instrument_set_id' => InstrumentSet::first()->id,
            'quantity' => 1,
            'status' => $status,
            'status_changed_at' => now(),
            'origin_unit_id' => $this->ibs->id,
        ]);

        app(\App\Services\PackageTransitionService::class)->recordCreation($package, $this->cssd);

        return $package;
    }

    /**
     * Mulai satu siklus untuk tiap mesin bawaan, dipetakan per metode, supaya
     * tiap paket bisa discan masuk ke siklus yang metodenya cocok.
     *
     * @return array<string, int>
     */
    private function startCyclesPerMethod(\App\Models\User $operator): array
    {
        $service = app(\App\Services\SterilizationCycleService::class);

        return \App\Models\Sterilizer::active()->get()
            ->mapWithKeys(fn ($s) => [$s->method->value => $service->start($s, $operator)->id])
            ->all();
    }

    /** Mesin selesai & lolos untuk semua siklus yang berjalan (sebelum cek label steril). */
    private function finishRunningCycles(\App\Models\User $operator): void
    {
        $service = app(\App\Services\SterilizationCycleService::class);

        foreach (\App\Models\SterilizationCycle::running()->get() as $cycle) {
            $service->finish($cycle, ['chemical_indicator_pass' => true], $operator);
        }
    }
}
