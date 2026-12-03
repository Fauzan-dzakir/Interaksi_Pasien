<?php

namespace Tests\Feature;

use App\Enums\PackageStatus;
use App\Enums\PackageType;
use App\Livewire\Cssd\OrderIntake;
use App\Livewire\Unit\OrderCreate;
use App\Models\DeliveryOrder;
use App\Models\InstrumentSet;
use App\Models\Package;
use App\Models\Unit;
use App\Models\User;
use App\Services\PublicCodeGenerator;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Unit cukup mendeklarasikan nama set/alat + jumlah (label sudah terbuang
 * bersama bungkus steril). Sistem memilih sendiri paket yang dikirim:
 * yang sudah ditandai dipakai dulu, lalu ED terdekat.
 */
class DeclarationAllocationTest extends TestCase
{
    use RefreshDatabase;

    private User $nakes;

    private Unit $ibs;

    private InstrumentSet $set;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Storage::fake('public');

        $this->nakes = User::firstWhere('email', 'ibs@rskemenkes.test');
        $this->ibs = Unit::firstWhere('code', 'IBS');
        $this->set = InstrumentSet::firstWhere('code', 'SET-MINOR');
    }

    private function heldSet(PackageStatus $status, int $expiresInDays): Package
    {
        return Package::create([
            'public_code' => app(PublicCodeGenerator::class)->generate(),
            'package_type' => PackageType::Set,
            'instrument_set_id' => $this->set->id,
            'quantity' => 1,
            'status' => $status,
            'status_changed_at' => now(),
            'sterilization_expired_at' => now()->addDays($expiresInDays),
            'origin_unit_id' => $this->ibs->id,
        ]);
    }

    private function submitOrder(int $quantity): DeliveryOrder
    {
        Livewire::actingAs($this->nakes)
            ->test(OrderCreate::class)
            ->set('pickup_location_id', 'other')
            ->set('new_location_name', 'OK 1')
            ->set('photos', [UploadedFile::fake()->image('a.jpg')])
            ->set('catalogLines.0.instrument_set_id', (string) $this->set->id)
            ->set('catalogLines.0.quantity', $quantity)
            ->call('save')
            ->assertHasNoErrors();

        return DeliveryOrder::latest('id')->firstOrFail();
    }

    #[Test]
    public function paket_yang_ditandai_dipakai_didahulukan_lalu_ed_terdekat(): void
    {
        $receivedSoon = $this->heldSet(PackageStatus::PickedUp, 10);
        $receivedLater = $this->heldSet(PackageStatus::PickedUp, 90);
        $inUse = $this->heldSet(PackageStatus::InUse, 150);

        $order = $this->submitOrder(2);

        $this->assertEqualsCanonicalizing(
            [$inUse->id, $receivedSoon->id],
            $order->declaredPackages()->pluck('packages.id')->all(),
        );
        $this->assertFalse($order->declaredPackages->contains($receivedLater));
    }

    #[Test]
    public function jumlah_melebihi_stok_tetap_tercatat_dan_paket_lain_tidak_dipakai_dua_kali(): void
    {
        $only = $this->heldSet(PackageStatus::InUse, 30);

        $first = $this->submitOrder(3);
        $this->assertSame([$only->id], $first->declaredPackages()->pluck('packages.id')->all());
        $this->assertSame(3, (int) $first->declaredItems()->sum('quantity'));

        // Order kedua tidak boleh mengambil paket yang sama selama order pertama belum didata.
        $second = $this->submitOrder(1);
        $this->assertSame(0, $second->declaredPackages()->count());
    }

    #[Test]
    public function pendataan_menutup_paket_hasil_pencocokan_dan_prefill_memakai_jumlah_deklarasi(): void
    {
        $a = $this->heldSet(PackageStatus::InUse, 30);
        $b = $this->heldSet(PackageStatus::PickedUp, 60);

        $order = $this->submitOrder(3);

        Livewire::actingAs(User::firstWhere('email', 'cssd1@rskemenkes.test'))
            ->test(OrderIntake::class, ['order' => $order])
            ->call('prefillFromDeclaration')
            ->assertSet('lines.0.quantity', 3)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(PackageStatus::Returned, $a->fresh()->status);
        $this->assertSame(PackageStatus::Returned, $b->fresh()->status);
        $this->assertSame(3, $order->fresh()->packages()->count());
    }
}
