<?php

namespace App\Livewire\Cssd;

use App\Enums\PackageStatus;
use App\Enums\SterilizationMethod;
use App\Models\Package;
use App\Models\SterilizationCycle;
use App\Models\Sterilizer;
use App\Services\SterilizationCycleService;
use InvalidArgumentException;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Siklus mesin sterilisasi ("load") — pengganti lembar pencatatan manual.
 *
 * Alur: mulai siklus untuk satu mesin -> scan paket di Stasiun Scan tahap
 * "Sterilisasi" (memilih siklus ini) -> mesin selesai -> isi parameter &
 * hasil indikator. Indikator gagal = siklus GAGAL, paketnya ditarik otomatis.
 *
 * Admin juga bisa mengelola daftar mesin dan mengoreksi catatan siklus.
 */
class SterilizationCycles extends Component
{
    use WithPagination;

    public string $sterilizerId = '';

    /** Siklus yang sedang diisi hasilnya (form "Selesai"). */
    public ?int $finishingId = null;

    public string $temperature = '';

    public string $pressure = '';

    public string $exposure = '';

    public string $chemicalPass = '1';

    public string $biologicalPass = '';

    public string $notes = '';

    /** Koreksi catatan siklus oleh Admin. */
    public ?int $editingId = null;

    public string $editNotes = '';

    // --- Admin: kelola mesin ---
    public string $newSterilizerName = '';

    public string $newSterilizerMethod = 'autoclave';

    public function startCycle(SterilizationCycleService $service): void
    {
        $this->authorize('advanceStage', Package::class);
        $this->validate(['sterilizerId' => ['required', 'exists:sterilizers,id']], [], ['sterilizerId' => 'mesin']);

        try {
            $cycle = $service->start(Sterilizer::findOrFail($this->sterilizerId), auth()->user());
        } catch (InvalidArgumentException $e) {
            $this->addError('sterilizerId', $e->getMessage());

            return;
        }

        $this->reset('sterilizerId');
        session()->flash('status', "Siklus {$cycle->cycle_number} dimulai. Scan paket di Stasiun Scan tahap Sterilisasi dan pilih siklus ini.");
    }

    public function openFinish(int $cycleId): void
    {
        $this->reset(['temperature', 'pressure', 'exposure', 'biologicalPass', 'notes']);
        $this->chemicalPass = '1';
        $this->finishingId = $cycleId;
    }

    public function finishCycle(SterilizationCycleService $service): void
    {
        $this->authorize('advanceStage', Package::class);

        $data = $this->validate([
            'temperature' => ['nullable', 'numeric', 'between:0,999'],
            'pressure' => ['nullable', 'numeric', 'between:0,99'],
            'exposure' => ['nullable', 'integer', 'between:0,9999'],
            'chemicalPass' => ['required', 'in:0,1'],
            'biologicalPass' => ['nullable', 'in:0,1'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], [], [
            'temperature' => 'suhu', 'pressure' => 'tekanan', 'exposure' => 'lama paparan',
            'chemicalPass' => 'hasil indikator kimia', 'biologicalPass' => 'hasil indikator biologi',
        ]);

        $cycle = SterilizationCycle::findOrFail($this->finishingId);

        try {
            $result = $service->finish($cycle, [
                'temperature_c' => $data['temperature'] !== '' ? (float) $data['temperature'] : null,
                'pressure_bar' => $data['pressure'] !== '' ? (float) $data['pressure'] : null,
                'exposure_minutes' => $data['exposure'] !== '' ? (int) $data['exposure'] : null,
                'chemical_indicator_pass' => $data['chemicalPass'] === '1',
                'biological_indicator_pass' => $data['biologicalPass'] === '' ? null : $data['biologicalPass'] === '1',
                'notes' => $data['notes'] ?: null,
            ], auth()->user());
        } catch (InvalidArgumentException $e) {
            $this->addError('chemicalPass', $e->getMessage());

            return;
        }

        $this->finishingId = null;

        $message = $cycle->fresh()->result->value === 'failed'
            ? "Siklus {$cycle->cycle_number} GAGAL. {$result['recalled']} paket ditarik ke Pengemasan untuk disterilkan ulang."
                .($result['outside']->isNotEmpty() ? " {$result['outside']->count()} paket sudah di unit — unitnya sudah diberi notifikasi." : '')
            : "Siklus {$cycle->cycle_number} lolos. Lanjutkan cek label steril di Stasiun Scan.";

        session()->flash('status', $message);
    }

    /** Hasil indikator biologi yang keluar belakangan (lihat SterilizationCycleService). */
    public function recordBiological(int $cycleId, string $pass, SterilizationCycleService $service): void
    {
        $this->authorize('advanceStage', Package::class);
        $cycle = SterilizationCycle::findOrFail($cycleId);

        try {
            $result = $service->recordBiologicalResult($cycle, $pass === '1', auth()->user());
        } catch (InvalidArgumentException $e) {
            session()->flash('status', $e->getMessage());

            return;
        }

        session()->flash('status', $pass === '1'
            ? "Indikator biologi siklus {$cycle->cycle_number} lolos."
            : "Siklus {$cycle->cycle_number} GAGAL (indikator biologi). {$result['recalled']} paket ditarik ke Pengemasan."
                .($result['outside']->isNotEmpty() ? " {$result['outside']->count()} paket sudah di unit — unitnya sudah diberi notifikasi." : ''));
    }

    public function openEdit(int $cycleId): void
    {
        abort_unless(auth()->user()->isAdmin(), 403);
        $this->editingId = $cycleId;
        $this->editNotes = (string) SterilizationCycle::findOrFail($cycleId)->notes;
    }

    /** Admin mengoreksi catatan siklus. Hasil lolos/gagal tidak diubah di sini karena memicu recall. */
    public function saveEdit(): void
    {
        abort_unless(auth()->user()->isAdmin(), 403);
        $this->validate(['editNotes' => ['nullable', 'string', 'max:1000']]);

        $cycle = SterilizationCycle::findOrFail($this->editingId);
        $stamp = now()->format('d/m/Y H:i').' oleh '.auth()->user()->name;
        $cycle->update(['notes' => trim($this->editNotes)."\n[Dikoreksi Admin {$stamp}]"]);

        $this->editingId = null;
        session()->flash('status', "Catatan siklus {$cycle->cycle_number} dikoreksi.");
    }

    public function addSterilizer(): void
    {
        abort_unless(auth()->user()->isAdmin(), 403);
        $this->validate([
            'newSterilizerName' => ['required', 'string', 'max:100'],
            'newSterilizerMethod' => ['required', 'in:'.implode(',', array_keys(SterilizationMethod::options()))],
        ], [], ['newSterilizerName' => 'nama mesin', 'newSterilizerMethod' => 'metode']);

        Sterilizer::create(['name' => $this->newSterilizerName, 'method' => $this->newSterilizerMethod]);
        $this->reset('newSterilizerName');
    }

    public function toggleSterilizer(int $id): void
    {
        abort_unless(auth()->user()->isAdmin(), 403);
        $sterilizer = Sterilizer::findOrFail($id);
        $sterilizer->update(['is_active' => ! $sterilizer->is_active]);
    }

    public function render()
    {
        // Paket yang sudah dikemas dan menunggu mesin, per metode — dasar keputusan
        // tim CSSD kapan mesin Plasma/EO dijalankan (jumlah cukup, atau ada CITO).
        $waiting = Package::query()
            ->whereIn('status', [PackageStatus::Packaging, PackageStatus::AwaitingCycle])
            ->with(['item', 'instrumentSet', 'currentDeliveryOrder'])
            ->get()
            ->groupBy(fn (Package $p) => $p->effectiveSterilizationMethod()->value);

        return view('livewire.cssd.sterilization-cycles', [
            'sterilizers' => Sterilizer::orderBy('name')->get(),
            'methodOptions' => SterilizationMethod::options(),
            'waiting' => collect(SterilizationMethod::cases())->map(fn (SterilizationMethod $m) => [
                'method' => $m,
                'count' => $waiting->get($m->value, collect())->count(),
                'cito' => $waiting->get($m->value, collect())->filter(fn (Package $p) => $p->currentDeliveryOrder?->is_cito)->count(),
            ]),
            'running' => SterilizationCycle::running()
                ->with(['sterilizer', 'operator', 'packages.item', 'packages.instrumentSet'])
                ->orderBy('started_at')
                ->get(),
            'history' => SterilizationCycle::query()
                ->where('result', '!=', 'running')
                ->with(['sterilizer', 'operator'])
                ->withCount('packages')
                ->latest('started_at')
                ->paginate(10),
            'isAdmin' => auth()->user()->isAdmin(),
        ]);
    }
}
