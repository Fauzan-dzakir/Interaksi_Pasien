<?php

namespace Tests\Feature;

use App\Enums\ScanStation;
use App\Models\DeliveryOrder;
use App\Models\Package;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\FinalSimulationSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Membuka setiap halaman untuk tiap peran di atas data simulasi lengkap
 * (FinalSimulationSeeder), supaya error di Blade/Livewire — mis. variabel
 * yang salah nama — langsung ketahuan tanpa harus klik satu per satu.
 *
 * Pakai DatabaseMigrations (bukan RefreshDatabase) karena seeder simulasi
 * memakai TRUNCATE, yang memutus transaksi test di MariaDB.
 */
class RouteSmokeTest extends TestCase
{
    use DatabaseMigrations;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(FinalSimulationSeeder::class);
    }

    private function user(string $email): User
    {
        return User::firstWhere('email', $email);
    }

    /** @param array<int, string> $urls */
    private function assertPagesOk(User $user, array $urls): void
    {
        foreach ($urls as $url) {
            $response = $this->actingAs($user)->get($url);
            $this->assertSame(200, $response->status(), "Halaman {$url} gagal dibuka oleh {$user->email}.");
        }
    }

    #[Test]
    public function semua_halaman_admin_terbuka(): void
    {
        $package = Package::query()->first();

        $this->assertPagesOk($this->user('admin@rskemenkes.test'), [
            '/admin', '/admin/unit', '/admin/alat', '/admin/set-alat', '/admin/lokasi',
            '/admin/pengguna', '/admin/telusur', '/notifikasi', '/panduan',
            "/alat/{$package->id}",
        ]);
    }

    #[Test]
    public function semua_halaman_cssd_terbuka(): void
    {
        $order = DeliveryOrder::query()->has('packages')->first();
        $package = Package::query()->first();
        $unit = Unit::query()->firstWhere('code', 'IBS');

        $urls = [
            '/cssd', '/cssd/order', "/cssd/order/{$order->id}", '/cssd/scan', '/cssd/label',
            '/cssd/ganti-barcode', '/cssd/distribusi', "/cssd/distribusi?unit={$unit->id}",
            '/cssd/telusur', '/cssd/pemantauan-gas', '/notifikasi', '/panduan',
            "/alat/{$package->id}",
        ];

        foreach (ScanStation::cases() as $station) {
            $urls[] = "/cssd/scan?stasiun={$station->value}";
        }

        $this->assertPagesOk($this->user('cssd1@rskemenkes.test'), $urls);
    }

    #[Test]
    public function semua_halaman_unit_terbuka(): void
    {
        $nakes = $this->user('ibs@rskemenkes.test');
        $order = DeliveryOrder::query()->where('origin_unit_id', $nakes->unit_id)->first();
        $package = Package::query()->where('origin_unit_id', $nakes->unit_id)->first();

        $this->assertPagesOk($nakes, [
            '/unit', '/unit/order', '/unit/order/buat', "/unit/order/{$order->id}",
            '/unit/penerimaan', '/unit/scan-terima', '/unit/pendataan-alat',
            '/notifikasi', '/panduan', "/alat/{$package->id}",
        ]);
    }

    #[Test]
    public function halaman_detail_setiap_status_paket_terbuka(): void
    {
        $admin = $this->user('admin@rskemenkes.test');

        // Satu paket per status yang ada di data simulasi — tiap status punya
        // tampilan/checklist berbeda di halaman detail.
        $samples = Package::query()->get()->unique(fn (Package $p) => $p->status->value);

        $this->assertGreaterThan(3, $samples->count());

        $this->assertPagesOk($admin, $samples->map(fn (Package $p) => "/alat/{$p->id}")->all());
    }
}
