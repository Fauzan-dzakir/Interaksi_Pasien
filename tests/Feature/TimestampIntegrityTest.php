<?php

namespace Tests\Feature;

use App\Enums\DeliveryOrderStatus;
use App\Models\DeliveryOrder;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Regresi: MariaDB lama memberi ON UPDATE CURRENT_TIMESTAMP diam-diam ke kolom
 * TIMESTAMP pertama, sehingga "waktu kirim" tertimpa tiap status order berubah.
 */
class TimestampIntegrityTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function waktu_kirim_order_tidak_berubah_saat_status_order_diperbarui(): void
    {
        $this->seed(DatabaseSeeder::class);
        $sentAt = now()->subDays(2)->startOfMinute();

        $order = DeliveryOrder::forceCreate([
            'order_number' => 'DO-TEST-0001',
            'origin_unit_id' => Unit::firstWhere('code', 'IBS')->id,
            'submitted_by_user_id' => User::firstWhere('email', 'ibs@rskemenkes.test')->id,
            'sent_at' => $sentAt,
            'box_count' => 1,
            'status' => DeliveryOrderStatus::PendingCssdIntake,
        ]);

        $this->travel(1)->hours();
        $order->update(['status' => DeliveryOrderStatus::Processing]);

        $this->assertTrue($order->fresh()->sent_at->equalTo($sentAt));
    }
}
