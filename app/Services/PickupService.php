<?php

namespace App\Services;

use App\Enums\DeliveryMethod;
use App\Enums\PackageStatus;
use App\Enums\ScanInputMethod;
use App\Exceptions\InvalidTransitionException;
use App\Models\Package;
use App\Models\Pickup;
use App\Models\User;
use App\Notifications\ItemsReadyForPickup;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use InvalidArgumentException;

/**
 * Serah-terima alat steril dari CSSD kembali ke unit — menutup satu siklus.
 * Mencakup dua jalur pada alur: diambil unit, atau "Dikirim Langsung" oleh CSSD.
 */
class PickupService
{
    public function __construct(
        private readonly DocumentNumberGenerator $numbers,
        private readonly PackageTransitionService $transitions,
        private readonly DeliveryOrderService $orders,
    ) {}

    /**
     * CSSD menyiapkan alat untuk satu unit: status berpindah ke "Diantar ke Unit"
     * dan unit langsung diberi notifikasi.
     *
     * @param  array<int, int>  $packageIds
     */
    public function dispatch(
        User $staff,
        int $unitId,
        array $packageIds,
        DeliveryMethod $method,
        ?string $receiverName = null,
        ?string $notes = null,
    ): Pickup {
        if ($packageIds === []) {
            throw new InvalidArgumentException('Pilih minimal satu alat untuk diserahkan.');
        }

        return DB::transaction(function () use ($staff, $unitId, $packageIds, $method, $receiverName, $notes) {
            $packages = Package::whereIn('id', $packageIds)
                ->where('origin_unit_id', $unitId)
                ->get();

            if ($packages->count() !== count($packageIds)) {
                throw new InvalidArgumentException('Ada alat yang tidak ditemukan atau bukan milik unit ini.');
            }

            $pickup = Pickup::create([
                'pickup_number' => $this->numbers->pickup(),
                'origin_unit_id' => $unitId,
                'delivery_method' => $method,
                'dispatched_by_user_id' => $staff->id,
                'dispatched_at' => now(),
                'receiver_name' => $receiverName,
                'notes' => $notes,
            ]);

            foreach ($packages as $package) {
                $this->transitions->transition(
                    $package,
                    PackageStatus::ReadyForPickup,
                    $staff,
                    ScanInputMethod::Manual,
                    'Distribusi',
                    "Disiapkan pada {$pickup->pickup_number} ({$method->label()}).",
                );

                $pickup->packages()->attach($package->id);
            }

            $this->notifyUnit($pickup, $packages->count());

            return $pickup->refresh();
        });
    }

    /**
     * Unit menekan "Diterima" — inilah titik yang membuktikan alat berpindah
     * tanggung jawab dari CSSD ke unit, lengkap dengan siapa & jam berapa.
     */
    public function confirmReceipt(Pickup $pickup, User $receiver): Pickup
    {
        return DB::transaction(function () use ($pickup, $receiver) {
            if ($pickup->isConfirmed()) {
                return $pickup;
            }

            $affectedOrders = collect();

            foreach ($pickup->packages as $package) {
                $this->transitions->transition(
                    $package,
                    PackageStatus::PickedUp,
                    $receiver,
                    ScanInputMethod::Manual,
                    'Konfirmasi Penerimaan Unit',
                    "Diterima unit pada {$pickup->pickup_number}.",
                );

                if ($package->currentDeliveryOrder) {
                    $affectedOrders->put($package->currentDeliveryOrder->id, $package->currentDeliveryOrder);
                }
            }

            $pickup->update([
                'confirmed_by_user_id' => $receiver->id,
                'confirmed_at' => now(),
            ]);

            // Order dianggap selesai kalau seluruh alat di dalamnya sudah kembali ke unit.
            foreach ($affectedOrders as $order) {
                $this->orders->syncStatus($order->fresh(), $receiver);
            }

            return $pickup->refresh();
        });
    }

    /**
     * Unit men-scan label SATU paket saat diantar CSSD ("Scan Terima"). Paket
     * berpindah ke "Diterima Unit"; begitu seluruh paket dalam serah
     * terima PU-... yang sama sudah discan, serah terima itu ikut terkonfirmasi
     * — sama efeknya dengan menekan "Diterima" di kotak masuk.
     *
     * @return bool true bila status paket benar-benar berubah, false bila scan berulang.
     *
     * @throws InvalidTransitionException
     */
    public function confirmPackageReceipt(Package $package, User $receiver): bool
    {
        return DB::transaction(function () use ($package, $receiver) {
            $changed = $this->transitions->transition(
                $package,
                PackageStatus::PickedUp,
                $receiver,
                ScanInputMethod::HidScanner,
                'Scan Terima oleh Unit',
            );

            $pickup = $package->pickups()->whereNull('confirmed_at')->with('packages')->first();

            if ($pickup && $pickup->packages->every(fn (Package $p) => $p->status !== PackageStatus::ReadyForPickup)) {
                $pickup->update([
                    'confirmed_by_user_id' => $receiver->id,
                    'confirmed_at' => now(),
                ]);
            }

            if ($package->currentDeliveryOrder) {
                $this->orders->syncStatus($package->currentDeliveryOrder->fresh(), $receiver);
            }

            return $changed;
        });
    }

    private function notifyUnit(Pickup $pickup, int $packageCount): void
    {
        $recipients = User::active()->where('unit_id', $pickup->origin_unit_id)->get();

        if ($recipients->isNotEmpty()) {
            Notification::send($recipients, new ItemsReadyForPickup($pickup, $packageCount));
        }
    }
}
