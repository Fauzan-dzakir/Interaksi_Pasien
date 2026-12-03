<?php

namespace App\Console\Commands;

use App\Enums\DeliveryOrderStatus;
use App\Enums\PackageStatus;
use App\Enums\ScanInputMethod;
use App\Models\DeliveryOrder;
use App\Models\DeliveryOrderEvent;
use App\Models\Package;
use App\Models\PackageEvent;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Membersihkan data yang memakan ruang hosting — TANPA menghapus jejak.
 *
 * Yang TIDAK PERNAH dihapus: order, paket, riwayat perpindahan (event), siklus
 * mesin. Barisnya kecil, dan itulah bukti telusur alat steril (mis. paket dari
 * siklus gagal dipakai ke pasien siapa). Versi lama perintah ini menghapus order
 * dengan bulk delete, sehingga riwayatnya ikut terhapus lewat cascade.
 *
 * Yang dibersihkan:
 * 1. File foto kondisi alat pada order yang sudah selesai/dibatalkan lama.
 * 2. File foto sterilisasi pada paket yang sudah ditutup lama.
 * 3. Notifikasi yang sudah dibaca lama.
 * Setiap foto yang dihapus dicatat di riwayat order/paket terkait.
 *
 * Dijadwalkan harian di routes/console.php (butuh cron cPanel `schedule:run`).
 */
class CleanupOldData extends Command
{
    protected $signature = 'cssd:cleanup-old-data
        {--photo-days=180 : Hapus file foto order/paket yang sudah ditutup lebih dari N hari}
        {--notification-days=90 : Hapus notifikasi yang sudah dibaca lebih dari N hari}
        {--dry-run : Hanya tampilkan jumlah yang akan dibersihkan, tanpa menghapus apa pun}';

    protected $description = 'Bersihkan file foto & notifikasi lama tanpa menghapus jejak order/paket';

    private const CLOSED_PACKAGE_STATUSES = [
        PackageStatus::Returned, PackageStatus::Superseded, PackageStatus::Retired, PackageStatus::Lost,
    ];

    public function handle(): int
    {
        $photoDays = max(30, (int) $this->option('photo-days'));
        $notificationDays = max(7, (int) $this->option('notification-days'));
        $dryRun = (bool) $this->option('dry-run');
        $photoCutoff = now()->subDays($photoDays);

        $orders = DeliveryOrder::query()
            ->whereIn('status', [DeliveryOrderStatus::Completed, DeliveryOrderStatus::Cancelled])
            ->where('updated_at', '<', $photoCutoff)
            ->whereNotNull('photos');

        $packages = Package::query()
            ->whereIn('status', self::CLOSED_PACKAGE_STATUSES)
            ->where('status_changed_at', '<', $photoCutoff)
            ->whereNotNull('sterilization_photos');

        $notifications = DB::table('notifications')
            ->whereNotNull('read_at')
            ->where('read_at', '<', now()->subDays($notificationDays));

        if ($dryRun) {
            $this->info("[dry-run] Order dengan foto lama: {$orders->count()}");
            $this->info("[dry-run] Paket tertutup dengan foto sterilisasi lama: {$packages->count()}");
            $this->info("[dry-run] Notifikasi terbaca lama: {$notifications->count()}");

            return self::SUCCESS;
        }

        $orderFiles = 0;
        $orders->chunkById(100, function ($chunk) use (&$orderFiles, $photoDays) {
            foreach ($chunk as $order) {
                $orderFiles += $this->deleteFiles($order->photos);

                DB::transaction(function () use ($order, $photoDays) {
                    $order->forceFill(['photos' => null])->saveQuietly();
                    DeliveryOrderEvent::create([
                        'delivery_order_id' => $order->id,
                        'from_status' => $order->status,
                        'to_status' => $order->status,
                        'actor_user_id' => null,
                        'note' => "Foto kondisi alat dihapus otomatis (retensi {$photoDays} hari) untuk menghemat ruang.",
                        'occurred_at' => now(),
                    ]);
                });
            }
        });

        $packageFiles = 0;
        $packages->chunkById(100, function ($chunk) use (&$packageFiles, $photoDays) {
            foreach ($chunk as $package) {
                $packageFiles += $this->deleteFiles($package->sterilization_photos);

                DB::transaction(function () use ($package, $photoDays) {
                    $package->forceFill(['sterilization_photos' => null])->saveQuietly();
                    PackageEvent::create([
                        'package_id' => $package->id,
                        'delivery_order_id' => $package->current_delivery_order_id,
                        'from_status' => $package->status,
                        'to_status' => $package->status,
                        'actor_user_id' => null,
                        'input_method' => ScanInputMethod::Manual,
                        'station_context' => 'Pembersihan Otomatis',
                        'note' => "Foto sterilisasi dihapus otomatis (retensi {$photoDays} hari).",
                        'is_admin_override' => false,
                        'occurred_at' => now(),
                    ]);
                });
            }
        });

        $notificationsDeleted = $notifications->delete();

        $summary = "Cleanup selesai: {$orderFiles} foto order, {$packageFiles} foto sterilisasi, {$notificationsDeleted} notifikasi dihapus.";
        $this->info($summary);
        Log::info($summary);

        return self::SUCCESS;
    }

    /** @return int jumlah file yang benar-benar terhapus */
    private function deleteFiles(?string $json): int
    {
        $paths = array_filter((array) json_decode((string) $json, true), 'is_string');
        $disk = Storage::disk('public');
        $deleted = 0;

        foreach ($paths as $path) {
            if ($disk->exists($path) && $disk->delete($path)) {
                $deleted++;
            }
        }

        return $deleted;
    }
}
