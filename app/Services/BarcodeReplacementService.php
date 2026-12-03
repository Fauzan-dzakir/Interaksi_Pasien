<?php

namespace App\Services;

use App\Enums\PackageType;
use App\Enums\PackageStatus;
use App\Enums\ScanInputMethod;
use App\Models\Package;
use App\Models\PackageEvent;
use App\Models\PackageSupersession;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Penggantian barcode setelah alat dinyatakan bersih ("mengubah barcode lama"
 * pada alur). Dipakai terutama saat beberapa alat lepasan dirakit kembali
 * menjadi satu set — beberapa barcode lama menyatu jadi satu barcode baru,
 * disertai foto set yang sudah dirakit.
 *
 * Barcode lama TIDAK dihapus, hanya ditandai 'superseded' dan ditautkan ke
 * barcode baru, sehingga riwayat lintas siklus tetap bisa ditelusuri saat audit.
 */
class BarcodeReplacementService
{
    public function __construct(
        private readonly PublicCodeGenerator $codes,
    ) {}

    /**
     * @param  array<int, int>  $oldPackageIds
     */
    public function replace(
        array $oldPackageIds,
        User $staff,
        PackageType $newType,
        ?int $instrumentSetId,
        ?int $itemId,
        int $quantity,
        ?string $reason = null,
        ?string $photoPath = null,
    ): Package {
        if ($oldPackageIds === []) {
            throw new InvalidArgumentException('Pilih minimal satu barcode lama untuk diganti.');
        }

        return DB::transaction(function () use ($oldPackageIds, $staff, $newType, $instrumentSetId, $itemId, $quantity, $reason, $photoPath) {
            $oldPackages = Package::whereIn('id', $oldPackageIds)->lockForUpdate()->get();

            if ($oldPackages->count() !== count($oldPackageIds)) {
                throw new InvalidArgumentException('Sebagian barcode lama tidak ditemukan.');
            }

            // Semua barcode lama harus milik unit yang sama, supaya kepemilikan
            // alat tidak tertukar antar unit saat perakitan ulang.
            $unitIds = $oldPackages->pluck('origin_unit_id')->unique();
            if ($unitIds->count() > 1) {
                throw new InvalidArgumentException('Barcode lama berasal dari unit berbeda dan tidak bisa digabung.');
            }

            foreach ($oldPackages as $old) {
                if (! $old->status->isActive()) {
                    throw new InvalidArgumentException("Barcode {$old->public_code} sudah tidak aktif dan tidak bisa diganti.");
                }

                // Perakitan ulang hanya di zona bersih sebelum dikemas — bukan alat
                // yang sudah steril, sudah di unit, atau masih kotor.
                if (! in_array($old->status, [PackageStatus::CleanlinessCheckPending, PackageStatus::CleanPendingPack], true)) {
                    throw new InvalidArgumentException("Barcode {$old->public_code} berstatus \"{$old->status->label()}\" — hanya bisa diganti setelah lolos cek kebersihan dan sebelum dikemas.");
                }

                if ($old->supersededBy()->exists()) {
                    throw new InvalidArgumentException("Barcode {$old->public_code} sudah pernah diganti sebelumnya.");
                }
            }

            $reference = $oldPackages->first();
            $now = now();

            $new = Package::create([
                'public_code' => $this->codes->generate(),
                'package_type' => $newType,
                'instrument_set_id' => $newType === PackageType::Set ? $instrumentSetId : null,
                'item_id' => $newType === PackageType::Individual ? $itemId : null,
                'quantity' => $newType === PackageType::Set ? 1 : $quantity,
                'status' => PackageStatus::CleanPendingPack,
                'status_changed_at' => $now,
                'origin_unit_id' => $reference->origin_unit_id,
                'current_delivery_order_id' => $reference->current_delivery_order_id,
                'delivery_order_line_id' => $reference->delivery_order_line_id,
                'assembled_photo_path' => $photoPath,
            ]);

            PackageEvent::create([
                'package_id' => $new->id,
                'delivery_order_id' => $new->current_delivery_order_id,
                'from_status' => null,
                'to_status' => PackageStatus::CleanPendingPack,
                'actor_user_id' => $staff->id,
                'input_method' => ScanInputMethod::Manual,
                'station_context' => 'Penggantian Barcode',
                'note' => 'Barcode baru menggantikan: '.$oldPackages->pluck('public_code')->join(', '),
                'occurred_at' => $now,
            ]);

            foreach ($oldPackages as $old) {
                $from = $old->status;

                $old->forceFill([
                    'status' => PackageStatus::Superseded,
                    'status_changed_at' => $now,
                ])->save();

                PackageEvent::create([
                    'package_id' => $old->id,
                    'delivery_order_id' => $old->current_delivery_order_id,
                    'from_status' => $from,
                    'to_status' => PackageStatus::Superseded,
                    'actor_user_id' => $staff->id,
                    'input_method' => ScanInputMethod::Manual,
                    'station_context' => 'Penggantian Barcode',
                    'note' => "Digantikan barcode baru {$new->public_code}.".($reason ? " Alasan: {$reason}" : ''),
                    'occurred_at' => $now,
                ]);

                PackageSupersession::create([
                    'old_package_id' => $old->id,
                    'new_package_id' => $new->id,
                    'created_by_user_id' => $staff->id,
                    'reason' => $reason,
                ]);
            }

            return $new->refresh();
        });
    }
}
