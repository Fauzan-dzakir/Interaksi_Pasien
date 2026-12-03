<?php

namespace App\Services;

use App\Enums\CycleResult;
use App\Enums\PackageStatus;
use App\Enums\ScanInputMethod;
use App\Enums\SterilizationMethod;
use App\Exceptions\InvalidTransitionException;
use App\Models\Package;
use App\Models\PackageEvent;
use App\Models\SterilizationCycle;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Satu-satunya pintu untuk mengubah status paket alat.
 *
 * Tiga jaminan yang diberikan kelas ini:
 *  1. Setiap perubahan status SELALU meninggalkan jejak audit (pelaku + waktu + metode input).
 *  2. Transisi yang tidak sah ditolak tegas — bukan didiamkan.
 *  3. Dua petugas yang men-scan alat yang sama bersamaan tidak bisa saling menimpa,
 *     karena baris dikunci (lockForUpdate) di dalam satu transaksi.
 */
class PackageTransitionService
{
    /**
     * Memindahkan paket ke tahap berikutnya.
     *
     * Bersifat idempotent: scan ganda ke status yang sama (mis. scanner HID
     * terpicu dua kali) diabaikan tanpa error dan tanpa jejak ganda.
     *
     * @return bool true bila status benar-benar berubah, false bila scan berulang.
     *
     * @throws InvalidTransitionException
     * @throws InvalidArgumentException siklus mesin paket belum selesai
     */
    public function transition(
        Package $package,
        PackageStatus $target,
        ?User $actor,
        ScanInputMethod $inputMethod = ScanInputMethod::Manual,
        ?string $station = null,
        ?string $note = null,
        array $metadata = [],
    ): bool {
        return DB::transaction(function () use ($package, $target, $actor, $inputMethod, $station, $note, $metadata) {
            /** @var Package $locked */
            $locked = Package::whereKey($package->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status === $target) {
                return false;
            }

            if (! $locked->status->canTransitionTo($target)) {
                throw new InvalidTransitionException($locked->status, $target, $locked->public_code);
            }

            // Paket baru boleh keluar mesin setelah siklusnya selesai dan lolos —
            // tanpa ini paket bisa sampai gudang/unit sebelum hasil indikator ada.
            if ($target === PackageStatus::SterileCheckPending && $locked->sterilization_cycle_id) {
                $cycle = SterilizationCycle::find($locked->sterilization_cycle_id);

                if ($cycle?->result === CycleResult::Running) {
                    throw new InvalidArgumentException(
                        "Siklus {$cycle->cycle_number} belum selesai — isi hasilnya di menu Siklus Mesin dulu."
                    );
                }
            }

            // Paket kedaluwarsa tidak boleh diantar ke unit atau dipakai ke pasien.
            if (in_array($target, [PackageStatus::ReadyForPickup, PackageStatus::InUse], true) && $locked->isSterileExpired()) {
                throw new InvalidArgumentException(
                    "Paket {$locked->public_code} sudah KEDALUWARSA steril sejak {$locked->sterilization_expired_at->format('d/m/Y')} — "
                    .'jangan dipakai, kirim balik ke CSSD untuk disterilkan ulang.'
                );
            }

            $this->apply($locked, $target, $actor, $inputMethod, $station, $note, $metadata, false);

            $package->refresh();

            return true;
        });
    }

    /**
     * Koreksi manual oleh Admin — boleh melompati peta transisi (mis. menandai
     * alat hilang, atau membetulkan salah scan petugas), tetapi alasannya WAJIB
     * diisi dan tetap tercatat sebagai jejak audit yang ditandai override.
     */
    public function adminOverride(
        Package $package,
        PackageStatus $target,
        User $admin,
        string $reason,
    ): bool {
        if (trim($reason) === '') {
            throw new InvalidArgumentException('Alasan koreksi wajib diisi.');
        }

        return DB::transaction(function () use ($package, $target, $admin, $reason) {
            /** @var Package $locked */
            $locked = Package::whereKey($package->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status === $target) {
                return false;
            }

            $this->apply($locked, $target, $admin, ScanInputMethod::Manual, 'Koreksi Admin', $reason, [], true);

            $package->refresh();

            return true;
        });
    }

    /**
     * Treatment untuk alat steril yang masa kedaluwarsanya sudah lewat sebelum
     * sempat diserahkan: alat tidak boleh didistribusikan, jadi dikirim balik
     * ke tahap Pengemasan agar dikemas dan disterilkan ulang. Dibuka untuk
     * petugas CSSD (bukan cuma Admin) karena ini bagian dari alur normal
     * menjaga keamanan pasien, bukan koreksi kesalahan.
     */
    public function flagExpiredForResterilization(Package $package, User $actor): bool
    {
        return DB::transaction(function () use ($package, $actor) {
            /** @var Package $locked */
            $locked = Package::whereKey($package->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status !== PackageStatus::InStorage) {
                throw new InvalidArgumentException('Hanya alat di gudang steril yang bisa ditandai kedaluwarsa.');
            }

            if (! $locked->sterilization_expired_at || $locked->sterilization_expired_at->isFuture()) {
                throw new InvalidArgumentException('Alat ini belum melewati masa kedaluwarsa sterilisasi.');
            }

            $this->apply(
                $locked,
                PackageStatus::Packaging,
                $actor,
                ScanInputMethod::Manual,
                'Kedaluwarsa Steril',
                'Masa sterilisasi lewat sebelum diserahkan — dikemas & disterilkan ulang.',
                [],
                false,
            );

            $package->refresh();

            return true;
        });
    }

    /**
     * Memasukkan paket ke siklus mesin yang sedang berjalan ("Sterilisasi").
     * Metode paket harus sama dengan metode mesin — paket Plasma tidak boleh
     * ikut siklus Autoclave. Tanggal steril & kedaluwarsa dicatat di sini.
     *
     * @throws InvalidTransitionException
     * @throws InvalidArgumentException
     */
    public function loadIntoCycle(
        Package $package,
        SterilizationCycle $cycle,
        ?User $actor,
        ScanInputMethod $inputMethod = ScanInputMethod::Manual,
    ): bool {
        if (! $cycle->isRunning()) {
            throw new InvalidArgumentException("Siklus {$cycle->cycle_number} sudah selesai — pilih siklus yang masih berjalan.");
        }

        $package->loadMissing(['item', 'instrumentSet']);
        $method = $package->effectiveSterilizationMethod();

        if ($method !== $cycle->method) {
            throw new InvalidArgumentException(
                "Paket {$package->public_code} metodenya {$method->label()}, tidak bisa masuk siklus {$cycle->method->label()}. "
                .'Ganti metode paket di halaman detailnya bila memang disengaja.'
            );
        }

        return $this->transition(
            $package,
            PackageStatus::Sterilizing,
            $actor,
            $inputMethod,
            "Sterilisasi — {$cycle->cycle_number}",
            null,
            ['sterilization_cycle_id' => $cycle->id],
        );
    }

    /**
     * Siklus mesin dinyatakan GAGAL (indikator tidak lolos): semua paket siklus
     * itu yang masih di CSSD ditarik kembali ke Pengemasan untuk dikemas &
     * disterilkan ulang. Melewati peta transisi (seperti flag kedaluwarsa),
     * tetapi tetap tercatat lengkap di jejak audit.
     *
     * @return array{recalled: int, outside: \Illuminate\Support\Collection<int, Package>}
     *         outside = paket siklus itu yang sudah keluar CSSD (perlu ditindaklanjuti manual).
     */
    public function recallFailedCycle(SterilizationCycle $cycle, User $actor): array
    {
        return DB::transaction(function () use ($cycle, $actor) {
            $recallable = [PackageStatus::Sterilizing, PackageStatus::SterileCheckPending, PackageStatus::InStorage];
            $recalled = 0;

            foreach ($cycle->packages()->lockForUpdate()->get() as $package) {
                if (! in_array($package->status, $recallable, true)) {
                    continue;
                }

                $this->apply(
                    $package,
                    PackageStatus::Packaging,
                    $actor,
                    ScanInputMethod::Manual,
                    'Recall Siklus Gagal',
                    "Siklus {$cycle->cycle_number} gagal — dikemas & disterilkan ulang.",
                    [],
                    false,
                );
                $package->forceFill(['sterilized_at' => null, 'sterilization_expired_at' => null])->save();
                $recalled++;
            }

            $outside = $cycle->packages()
                ->whereIn('status', [PackageStatus::ReadyForPickup, PackageStatus::PickedUp, PackageStatus::InUse])
                ->get();

            return ['recalled' => $recalled, 'outside' => $outside];
        });
    }

    /**
     * Petugas CSSD mengganti metode sterilisasi satu paket (default dari master
     * alat/set). Hanya sebelum paket masuk mesin. Tercatat di jejak audit
     * sebagai catatan, tanpa mengubah status.
     */
    public function changeSterilizationMethod(Package $package, SterilizationMethod $method, User $actor): void
    {
        $allowed = [PackageStatus::CleanPendingPack, PackageStatus::Packaging, PackageStatus::AwaitingCycle];

        if (! in_array($package->status, $allowed, true)) {
            throw new InvalidArgumentException('Metode hanya bisa diganti sebelum paket masuk mesin.');
        }

        DB::transaction(function () use ($package, $method, $actor) {
            $old = $package->effectiveSterilizationMethod();
            $package->forceFill(['sterilization_method' => $method])->save();

            PackageEvent::create([
                'package_id' => $package->id,
                'delivery_order_id' => $package->current_delivery_order_id,
                'from_status' => $package->status,
                'to_status' => $package->status,
                'actor_user_id' => $actor->id,
                'input_method' => ScanInputMethod::Manual,
                'station_context' => 'Ganti Metode Sterilisasi',
                'note' => "Metode diganti: {$old->label()} -> {$method->label()}.",
                'is_admin_override' => false,
                'occurred_at' => now(),
            ]);
        });
    }

    /**
     * Mencatat status awal saat paket pertama kali dibuat, supaya jejak audit
     * lengkap sejak detik pertama alat masuk sistem.
     */
    public function recordCreation(
        Package $package,
        ?User $actor,
        ?string $note = null,
    ): void {
        PackageEvent::create([
            'package_id' => $package->id,
            'delivery_order_id' => $package->current_delivery_order_id,
            'from_status' => null,
            'to_status' => $package->status,
            'actor_user_id' => $actor?->id,
            'input_method' => ScanInputMethod::Manual,
            'station_context' => 'Pendataan CSSD',
            'note' => $note,
            'is_admin_override' => false,
            'occurred_at' => now(),
        ]);
    }

    private function apply(
        Package $package,
        PackageStatus $target,
        ?User $actor,
        ScanInputMethod $inputMethod,
        ?string $station,
        ?string $note,
        array $metadata,
        bool $isOverride,
    ): void {
        $from = $package->status;

        $updates = [
            'status' => $target,
            'status_changed_at' => now(),
        ];

        // Masuk mesin = tanggal steril SEBENARNYA. Kedaluwarsa dihitung dari sini
        // (bukan diasumsikan hari itu juga), dengan metode yang berlaku untuk paket ini.
        if ($target === PackageStatus::Sterilizing) {
            $cycle = isset($metadata['sterilization_cycle_id'])
                ? SterilizationCycle::find($metadata['sterilization_cycle_id'])
                : null;
            $method = $cycle?->method ?? $package->effectiveSterilizationMethod();

            $updates['sterilization_method'] = $method;
            $updates['sterilization_cycle_id'] = $cycle?->id;
            $updates['sterilized_at'] = now();
            $updates['sterilization_expired_at'] = now()->addMonths($method->expirationMonths());
        }

        // Data lama yang masuk gudang tanpa tercatat tanggal sterilnya — hitung dari sekarang.
        if ($target === PackageStatus::InStorage && ! $package->sterilization_expired_at) {
            $method = $package->effectiveSterilizationMethod();
            $updates['sterilization_method'] = $method;
            $updates['sterilization_expired_at'] = now()->addMonths($method->expirationMonths());
        }

        $package->forceFill($updates)->save();

        PackageEvent::create([
            'package_id' => $package->id,
            'delivery_order_id' => $package->current_delivery_order_id,
            'from_status' => $from,
            'to_status' => $target,
            'actor_user_id' => $actor?->id,
            'input_method' => $inputMethod,
            'station_context' => $station,
            'note' => $note,
            'is_admin_override' => $isOverride,
            'metadata' => $metadata ?: null,
            'occurred_at' => now(),
        ]);
    }
}
