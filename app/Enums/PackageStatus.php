<?php

namespace App\Enums;

/**
 * Siklus hidup satu paket alat (satu barcode/QR).
 *
 * Alur normal:
 *   returned_dirty -> dirty_zone_washing -> dirty_zone_drying -> cleanliness_check_pending
 *   -> clean_pending_pack -> packaging -> [awaiting_cycle] -> sterilizing -> sterile_check_pending
 *   -> in_storage -> ready_for_pickup -> picked_up -> in_use -> returned
 *
 * "returned" menutup siklus paket ini: alatnya sudah dikirim balik ke CSSD dan
 * didata ulang sebagai paket BARU (kode label baru). Satu paket = satu siklus.
 *
 * Ada dua titik loop-back sesuai alur CSSD di lapangan:
 *   - cek kebersihan gagal  -> cuci ulang
 *   - cek label steril gagal -> kemas ulang atau cuci ulang (dipilih petugas)
 */
enum PackageStatus: string
{
    // --- Zona Kotor ---
    case ReturnedDirty = 'returned_dirty';
    case DirtyZoneWashing = 'dirty_zone_washing';
    case DirtyZoneDrying = 'dirty_zone_drying';
    case CleanlinessCheckPending = 'cleanliness_check_pending';

    // --- Zona Bersih ---
    case CleanPendingPack = 'clean_pending_pack';
    case Packaging = 'packaging';
    /** Sudah dikemas, menunggu siklus mesin berikutnya (Plasma/EO menunggu sampai cukup banyak, kecuali CITO). */
    case AwaitingCycle = 'awaiting_cycle';
    case Sterilizing = 'sterilizing';
    case SterileCheckPending = 'sterile_check_pending';

    // --- Siap Distribusi ---
    case InStorage = 'in_storage';
    case ReadyForPickup = 'ready_for_pickup';

    // --- Di tangan unit ---
    case PickedUp = 'picked_up';
    case InUse = 'in_use';

    // --- Akhir hidup satu paket ---
    /** Dikirim balik ke CSSD lewat order baru dan sudah didata ulang sebagai paket baru. */
    case Returned = 'returned';
    case Superseded = 'superseded';
    case Lost = 'lost';
    case Retired = 'retired';

    public function label(): string
    {
        return match ($this) {
            self::ReturnedDirty => 'Diterima CSSD (Kotor)',
            self::DirtyZoneWashing => 'Proses Pencucian',
            self::DirtyZoneDrying => 'Proses Pengeringan',
            self::CleanlinessCheckPending => 'Menunggu Cek Kebersihan',
            self::CleanPendingPack => 'Bersih, Menunggu Pengemasan',
            self::Packaging => 'Pengemasan & Pelabelan',
            self::AwaitingCycle => 'Menunggu Siklus Mesin',
            self::Sterilizing => 'Proses Sterilisasi',
            self::SterileCheckPending => 'Menunggu Cek Label Steril',
            self::InStorage => 'Tersimpan di Gudang Steril',
            self::ReadyForPickup => 'Diantar ke Unit',
            self::PickedUp => 'Diterima Unit',
            self::InUse => 'Sedang Dipakai',
            self::Returned => 'Dikirim Balik ke CSSD',
            self::Superseded => 'Barcode Diganti',
            self::Lost => 'Hilang',
            self::Retired => 'Tidak Dipakai Lagi',
        };
    }

    /** Zona yang ditampilkan ke unit — unit cukup tahu 3 kelompok besar, bukan 15 status. */
    public function zone(): ZoneBucket
    {
        return match ($this) {
            self::ReturnedDirty, self::DirtyZoneWashing,
            self::DirtyZoneDrying, self::CleanlinessCheckPending => ZoneBucket::Dirty,

            self::CleanPendingPack, self::Packaging, self::AwaitingCycle,
            self::Sterilizing, self::SterileCheckPending => ZoneBucket::Clean,

            self::InStorage, self::ReadyForPickup => ZoneBucket::ReadyForDistribution,

            self::PickedUp, self::InUse => ZoneBucket::AtUnit,

            self::Returned, self::Superseded, self::Lost, self::Retired => ZoneBucket::Closed,
        };
    }

    public function colorClasses(): string
    {
        return match ($this) {
            self::Lost => 'bg-red-50 text-red-700 ring-red-200',
            self::Returned, self::Superseded, self::Retired => 'bg-slate-100 text-slate-500 ring-slate-200',
            default => $this->zone()->colorClasses(),
        };
    }

    /** Paket masih hidup di alur (bukan status penutup). */
    public function isActive(): bool
    {
        return ! in_array($this, [self::Returned, self::Superseded, self::Lost, self::Retired], true);
    }

    /**
     * Peta transisi yang diizinkan. Sengaja eksplisit supaya scan di stasiun
     * yang salah (mis. alat kotor discan di stasiun cek steril) ditolak tegas —
     * ini konteks keselamatan pasien, tidak boleh gagal diam-diam.
     *
     * @return array<int, self>
     */
    public function allowedNext(): array
    {
        return match ($this) {
            self::ReturnedDirty => [self::DirtyZoneWashing],
            self::DirtyZoneWashing => [self::DirtyZoneDrying],
            self::DirtyZoneDrying => [self::CleanlinessCheckPending],
            // Lolos -> lanjut zona bersih. Gagal -> cuci ulang.
            self::CleanlinessCheckPending => [self::CleanPendingPack, self::DirtyZoneWashing],
            self::CleanPendingPack => [self::Packaging],
            // Autoclave biasanya langsung masuk mesin; Plasma/EO sering antre dulu.
            self::Packaging => [self::AwaitingCycle, self::Sterilizing],
            self::AwaitingCycle => [self::Sterilizing, self::Packaging],
            self::Sterilizing => [self::SterileCheckPending],
            // Lolos -> simpan. Gagal -> kemas ulang atau cuci ulang (petugas yang menilai).
            self::SterileCheckPending => [self::InStorage, self::Packaging, self::DirtyZoneWashing],
            self::InStorage => [self::ReadyForPickup],
            self::ReadyForPickup => [self::PickedUp],
            // PickedUp -> Returned: alat yang belum sempat dipakai tapi ikut dikirim balik.
            self::PickedUp => [self::InUse, self::Returned],
            // InUse -> PickedUp: unit boleh membatalkan tanda "dipakai" (mis. salah tandai/scan).
            // InUse -> Returned: alat dikirim balik ke CSSD. Paket ini TIDAK pernah kembali
            // jadi "returned_dirty" — CSSD mendata ulang lewat pendataan biasa dan alatnya
            // jadi paket BARU dengan label baru, lalu paket lama ini ditutup otomatis
            // (lihat DeliveryOrderService::recordIntake). Riwayat paket lama tetap permanen
            // di jejak audit (PackageEvent), bisa dilihat lewat Telusur Alat kapan pun.
            self::InUse => [self::PickedUp, self::Returned],
            self::Returned, self::Superseded, self::Lost, self::Retired => [],
        };
    }

    public function canTransitionTo(self $target): bool
    {
        return in_array($target, $this->allowedNext(), true);
    }

    /** Status yang boleh dipakai Admin sebagai koreksi/penutupan manual. */
    public static function adminOverrideTargets(): array
    {
        return [self::Lost, self::Retired];
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())
            ->mapWithKeys(fn (self $s) => [$s->value => $s->label()])
            ->all();
    }
}
