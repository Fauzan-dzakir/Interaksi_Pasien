<?php

namespace Tests\Feature;

use App\Enums\DeliveryOrderStatus;
use App\Enums\PackageStatus;
use App\Enums\PackageType;
use App\Models\DeliveryOrder;
use App\Models\Item;
use App\Models\Package;
use App\Models\PackageEvent;
use App\Models\Unit;
use App\Models\User;
use App\Services\PublicCodeGenerator;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CleanupOldDataTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function cleanup_menghapus_foto_lama_tapi_tidak_pernah_menghapus_jejak(): void
    {
        $this->seed(DatabaseSeeder::class);
        Storage::fake('public');
        Storage::disk('public')->put('orders/lama.jpg', 'x');
        Storage::disk('public')->put('orders/baru.jpg', 'x');
        Storage::disk('public')->put('sterilization/lama.jpg', 'x');

        $nakes = User::firstWhere('email', 'ibs@rskemenkes.test');
        $ibs = Unit::firstWhere('code', 'IBS');

        $makeOrder = fn (string $photo, string $number) => DeliveryOrder::forceCreate([
            'order_number' => $number,
            'origin_unit_id' => $ibs->id,
            'submitted_by_user_id' => $nakes->id,
            'sent_at' => now(),
            'box_count' => 1,
            'status' => DeliveryOrderStatus::Completed,
            'photos' => json_encode([$photo]),
        ]);

        $old = $makeOrder('orders/lama.jpg', 'DO-TEST-0001');
        $recent = $makeOrder('orders/baru.jpg', 'DO-TEST-0002');
        DB::table('delivery_orders')->where('id', $old->id)->update(['updated_at' => now()->subDays(200)]);

        $package = Package::create([
            'public_code' => app(PublicCodeGenerator::class)->generate(),
            'package_type' => PackageType::Individual,
            'item_id' => Item::firstWhere('code', 'ALT-001')->id,
            'quantity' => 1,
            'status' => PackageStatus::Returned,
            'status_changed_at' => now()->subDays(200),
            'origin_unit_id' => $ibs->id,
            'current_delivery_order_id' => $old->id,
        ]);
        $package->forceFill(['sterilization_photos' => json_encode(['sterilization/lama.jpg'])])->save();

        DB::table('notifications')->insert([
            'id' => (string) Str::uuid(), 'type' => 'x', 'notifiable_type' => User::class, 'notifiable_id' => $nakes->id,
            'data' => '{}', 'read_at' => now()->subDays(100), 'created_at' => now()->subDays(100), 'updated_at' => now(),
        ]);

        $this->artisan('cssd:cleanup-old-data --dry-run')->assertSuccessful();
        Storage::disk('public')->assertExists('orders/lama.jpg');

        $this->artisan('cssd:cleanup-old-data')->assertSuccessful();

        Storage::disk('public')->assertMissing('orders/lama.jpg');
        Storage::disk('public')->assertMissing('sterilization/lama.jpg');
        Storage::disk('public')->assertExists('orders/baru.jpg');
        $this->assertNull($old->fresh()->photos);
        $this->assertNotNull($recent->fresh()->photos);
        $this->assertSame(0, DB::table('notifications')->count());

        // Jejak tetap utuh: order, paket, dan riwayat tidak ikut terhapus.
        $this->assertNotNull($old->fresh());
        $this->assertNotNull($package->fresh());
        $this->assertTrue($old->events()->where('note', 'like', 'Foto kondisi alat dihapus%')->exists());
        $this->assertTrue(PackageEvent::where('package_id', $package->id)->where('station_context', 'Pembersihan Otomatis')->exists());
    }
}
