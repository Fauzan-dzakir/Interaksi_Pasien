<?php

namespace App\Services;

use App\Enums\CycleResult;
use App\Models\DeliveryOrder;
use App\Models\Package;
use App\Models\SterilizationCycle;
use App\Models\Sterilizer;
use App\Models\User;
use App\Notifications\PackageIssueReported;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use InvalidArgumentException;

/**
 * Siklus mesin sterilisasi (lihat docs/ALUR_SISTEM.md bagian 5).
 *
 * Satu mesin hanya boleh punya satu siklus berjalan. Kapan siklus dimulai
 * (mis. Plasma/EO menunggu sampai cukup banyak paket, kecuali CITO) adalah
 * keputusan operasional tim CSSD — sistem tidak memaksa jumlah minimal.
 */
class SterilizationCycleService
{
    public function __construct(
        private readonly DocumentNumberGenerator $numbers,
        private readonly PackageTransitionService $transitions,
        private readonly DeliveryOrderService $orders,
    ) {}

    public function start(Sterilizer $sterilizer, User $operator): SterilizationCycle
    {
        if (! $sterilizer->is_active) {
            throw new InvalidArgumentException("Mesin {$sterilizer->name} sedang nonaktif.");
        }

        return DB::transaction(function () use ($sterilizer, $operator) {
            $busy = SterilizationCycle::running()
                ->where('sterilizer_id', $sterilizer->id)
                ->lockForUpdate()
                ->exists();

            if ($busy) {
                throw new InvalidArgumentException("Mesin {$sterilizer->name} masih punya siklus berjalan — selesaikan dulu.");
            }

            return SterilizationCycle::create([
                'cycle_number' => $this->numbers->sterilizationCycle(),
                'sterilizer_id' => $sterilizer->id,
                'method' => $sterilizer->method,
                'operator_user_id' => $operator->id,
                'started_at' => now(),
                'result' => CycleResult::Running,
            ]);
        });
    }

    /**
     * Mesin selesai: catat parameter & hasil indikator sesuai lembar manual.
     * Bila ada indikator gagal, siklus berstatus GAGAL dan paketnya ditarik.
     *
     * @param  array{temperature_c?: ?float, pressure_bar?: ?float, exposure_minutes?: ?int, chemical_indicator_pass: bool, biological_indicator_pass?: ?bool, notes?: ?string}  $data
     * @return array{recalled: int, outside: \Illuminate\Support\Collection<int, Package>}
     */
    public function finish(SterilizationCycle $cycle, array $data, User $actor): array
    {
        if (! $cycle->isRunning()) {
            throw new InvalidArgumentException("Siklus {$cycle->cycle_number} sudah selesai.");
        }

        $failed = $data['chemical_indicator_pass'] === false || ($data['biological_indicator_pass'] ?? null) === false;

        $cycle->update([
            'finished_at' => now(),
            'temperature_c' => $data['temperature_c'] ?? null,
            'pressure_bar' => $data['pressure_bar'] ?? null,
            'exposure_minutes' => $data['exposure_minutes'] ?? null,
            'chemical_indicator_pass' => $data['chemical_indicator_pass'],
            'biological_indicator_pass' => $data['biological_indicator_pass'] ?? null,
            'notes' => $data['notes'] ?? null,
            'result' => $failed ? CycleResult::Failed : CycleResult::Passed,
        ]);

        if (! $failed) {
            return ['recalled' => 0, 'outside' => collect()];
        }

        return $this->recall($cycle, $actor);
    }

    /**
     * Hasil indikator biologi biasanya baru keluar beberapa jam sampai 1-2 hari
     * setelah mesin selesai. Dicatat belakangan di siklus yang sudah "Lolos";
     * bila gagal, siklus jadi GAGAL dan paketnya ditarik — termasuk yang sudah
     * terlanjur di gudang atau di unit.
     *
     * @return array{recalled: int, outside: \Illuminate\Support\Collection<int, Package>}
     */
    public function recordBiologicalResult(SterilizationCycle $cycle, bool $passed, User $actor): array
    {
        if ($cycle->result !== CycleResult::Passed || $cycle->biological_indicator_pass !== null) {
            throw new InvalidArgumentException("Hasil indikator biologi siklus {$cycle->cycle_number} sudah tercatat atau siklus belum selesai.");
        }

        $stamp = now()->format('d/m/Y H:i').' oleh '.$actor->name;
        $cycle->update([
            'biological_indicator_pass' => $passed,
            'result' => $passed ? CycleResult::Passed : CycleResult::Failed,
            'notes' => trim(($cycle->notes ?? '')."\n[Indikator biologi ".($passed ? 'lolos' : 'GAGAL')." — dicatat {$stamp}]"),
        ]);

        return $passed ? ['recalled' => 0, 'outside' => collect()] : $this->recall($cycle, $actor);
    }

    /** @return array{recalled: int, outside: \Illuminate\Support\Collection<int, Package>} */
    private function recall(SterilizationCycle $cycle, User $actor): array
    {
        $result = $this->transitions->recallFailedCycle($cycle, $actor);

        // Paket yang sudah terlanjur di unit wajib diberitahukan — jangan dipakai.
        foreach ($result['outside'] as $package) {
            $this->notifyUnit($package, $cycle);
        }

        // Paket yang ditarik kembali ke Pengemasan membuat ordernya "Sedang Diproses" lagi.
        $orderIds = $cycle->packages()->whereNotNull('current_delivery_order_id')->distinct()->pluck('current_delivery_order_id');
        foreach (DeliveryOrder::whereIn('id', $orderIds)->get() as $order) {
            $this->orders->syncStatus($order, $actor);
        }

        return $result;
    }

    private function notifyUnit(Package $package, SterilizationCycle $cycle): void
    {
        $recipients = User::active()->where('unit_id', $package->origin_unit_id)->get();

        if ($recipients->isNotEmpty()) {
            Notification::send($recipients, new PackageIssueReported(
                $package,
                'JANGAN DIPAKAI — siklus sterilisasi gagal',
                "{$package->displayName()} ({$package->public_code}) berasal dari siklus {$cycle->cycle_number} yang indikatornya gagal. Kembalikan ke CSSD untuk disterilkan ulang.",
            ));
        }
    }
}
