<?php

namespace App\Livewire\Unit;

use App\Enums\PackageType;
use App\Enums\PackageStatus;
use App\Enums\ScanInputMethod;
use App\Exceptions\InvalidTransitionException;
use App\Models\Package;
use App\Models\PackageUsageMark;
use App\Services\PackageTransitionService;
use App\Services\PublicCodeGenerator;
use InvalidArgumentException;
use Livewire\Component;

/**
 * Pendataan alat real-time di unit — pengganti daftar "Alat di Unit Ini" yang
 * dulu menempel di form Buat Order. Di sini alat yang sudah diambil dari CSSD
 * tapi BELUM dipakai (status "picked_up") ditandai pemakaiannya lewat scan atau
 * checklist isi set. Begitu ditandai dipakai, alat lepas dari daftar real-time
 * ini (pindah ke "in_use") dan baru muncul lagi di form Buat Order sebagai daftar
 * alat kotor yang siap dikirim balik (lihat OrderCreate — sekarang cuma tampilan,
 * tidak bisa diubah dari sana lagi).
 *
 * Barcode yang sama TIDAK pernah dipakai ulang untuk siklus kotor berikutnya —
 * begitu alat ini benar-benar dikirim balik, CSSD mendata ulang dan barcode baru
 * otomatis dibuat. Riwayat lengkap barcode lama ini tetap permanen di jejak audit.
 */
class UnitInventory extends Component
{
    public string $code = '';

    public string $feedback = '';

    public string $feedbackType = '';

    /** Scan/ketik kode label untuk menandai SATU alat/set langsung "sedang dipakai". */
    public function scanUsage(PackageTransitionService $transitions): void
    {
        $code = PublicCodeGenerator::normalize($this->code);
        $this->code = '';

        if ($code === '') {
            return;
        }

        $unit = auth()->user()->unit;

        $package = Package::where('public_code', $code)
            ->where('origin_unit_id', $unit?->id)
            ->whereIn('status', [PackageStatus::PickedUp, PackageStatus::InUse])
            ->with('instrumentSet.items')
            ->first();

        if (! $package) {
            $this->flash('error', "Kode {$code} tidak ditemukan di antara alat unit Anda yang belum dikirim balik ke CSSD.");

            return;
        }

        if ($package->status === PackageStatus::InUse) {
            $this->flash('info', "{$package->displayName()} ({$code}) sudah ditandai dipakai sebelumnya.");

            return;
        }

        if ($package->isSterileExpired()) {
            $this->flash('error', "{$package->displayName()} ({$code}) sudah KEDALUWARSA steril sejak {$package->sterilization_expired_at->format('d/m/Y')} — jangan dipakai, kirim balik ke CSSD.");

            return;
        }

        // Untuk set: scan barcode luarnya berarti seluruh isi set dipakai (tray dibuka).
        // Kalau cuma sebagian isi set yang dipakai, tandai lewat checklist di tabel, bukan scan ini.
        if ($package->package_type === PackageType::Set) {
            $now = now();
            foreach ($package->instrumentSet->items as $setItem) {
                PackageUsageMark::updateOrCreate(
                    ['package_id' => $package->id, 'item_id' => $setItem->id],
                    ['is_used' => true, 'marked_by_user_id' => auth()->id(), 'marked_at' => $now],
                );
            }
        }

        try {
            $transitions->transition(
                $package,
                PackageStatus::InUse,
                auth()->user(),
                ScanInputMethod::HidScanner,
                'Pendataan Alat di Unit — scan pemakaian',
            );
        } catch (InvalidTransitionException|InvalidArgumentException $e) {
            $this->flash('error', $e->getMessage());

            return;
        }

        $this->flash('success', "{$package->displayName()} ({$code}) ditandai sedang dipakai.");
    }

    /**
     * Alat "Per Barang" — satu QR satu unit fisik, jadi tinggal dibalik antara
     * "Sedang Dipakai" <-> "Sudah Diambil" (belum dipakai).
     */
    public function toggleIndividualUsage(int $packageId, PackageTransitionService $transitions): void
    {
        $package = Package::where('id', $packageId)
            ->where('origin_unit_id', auth()->user()->unit_id)
            ->firstOrFail();

        $target = $package->status === PackageStatus::InUse
            ? PackageStatus::PickedUp
            : PackageStatus::InUse;

        try {
            $transitions->transition(
                $package,
                $target,
                auth()->user(),
                ScanInputMethod::Manual,
                'Pendataan Alat di Unit — tandai pemakaian',
            );
        } catch (InvalidTransitionException|InvalidArgumentException $e) {
            $this->addError('packages', $e->getMessage());
        }
    }

    /**
     * Alat "Per Set" — satu QR mewakili satu set utuh, tapi unit perlu menandai
     * isinya satu per satu (mis. gunting dipakai, needle holder tidak).
     *
     * SENGAJA tidak langsung memindahkan status paket di sini — kalau langsung
     * dipindah begitu SATU item dicentang, set itu langsung hilang dari daftar
     * real-time ini (render() cuma tampilkan status PickedUp), padahal petugas
     * belum selesai mencentang sisa isi set yang lain. Perpindahan status baru
     * terjadi lewat confirmSetUsage() setelah petugas menekan tombol konfirmasi.
     */
    public function toggleSetItemMark(int $packageId, int $itemId): void
    {
        $package = Package::where('id', $packageId)
            ->where('origin_unit_id', auth()->user()->unit_id)
            ->firstOrFail();

        $mark = PackageUsageMark::firstOrNew([
            'package_id' => $package->id,
            'item_id' => $itemId,
        ]);

        $mark->is_used = ! $mark->is_used;
        $mark->marked_by_user_id = auth()->id();
        $mark->marked_at = now();
        $mark->save();
    }

    /**
     * Tombol konfirmasi per set — dipencet setelah petugas selesai mencentang
     * isi set yang dipakai (boleh satu atau beberapa sekaligus). Di sinilah
     * status paket baru benar-benar pindah ke "Sedang Dipakai".
     */
    public function confirmSetUsage(int $packageId, PackageTransitionService $transitions): void
    {
        $package = Package::where('id', $packageId)
            ->where('origin_unit_id', auth()->user()->unit_id)
            ->firstOrFail();

        $anyUsed = PackageUsageMark::where('package_id', $package->id)->where('is_used', true)->exists();

        if (! $anyUsed) {
            $this->addError('packages', 'Centang minimal satu alat dalam set ini sebelum konfirmasi.');

            return;
        }

        try {
            $transitions->transition(
                $package,
                PackageStatus::InUse,
                auth()->user(),
                ScanInputMethod::Manual,
                'Pendataan Alat di Unit — konfirmasi pemakaian isi set',
            );
        } catch (InvalidTransitionException|InvalidArgumentException $e) {
            $this->addError('packages', $e->getMessage());

            return;
        }

        $this->flash('success', "{$package->displayName()} ({$package->public_code}) ditandai sedang dipakai.");
    }

    private function flash(string $type, string $message): void
    {
        $this->feedbackType = $type;
        $this->feedback = $message;
        $this->dispatch('toast', type: $type, message: $message);
    }

    public function render()
    {
        $unit = auth()->user()->unit;

        return view('livewire.unit.unit-inventory', [
            'packages' => $unit
                ? Package::where('origin_unit_id', $unit->id)
                    ->where('status', PackageStatus::PickedUp)
                    ->with(['instrumentSet.items', 'item', 'usageMarks'])
                    ->orderBy('status_changed_at')
                    ->get()
                : collect(),
        ]);
    }
}
