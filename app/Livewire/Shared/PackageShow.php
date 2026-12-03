<?php

namespace App\Livewire\Shared;

use App\Enums\PackageQcStage;
use App\Enums\PackageStatus;
use App\Enums\SterilizationMethod;
use App\Exceptions\InvalidTransitionException;
use App\Models\Package;
use App\Models\PackageStageCheck;
use App\Models\User;
use App\Notifications\PackageIssueReported;
use App\Services\DeliveryOrderService;
use App\Services\PackageTransitionService;
use App\Services\QrCodeService;
use Illuminate\Support\Facades\Notification;
use InvalidArgumentException;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Halaman riwayat satu alat — inti pembuktian saat audit kehilangan:
 * menampilkan setiap perpindahan tahap lengkap dengan pelaku, jam, dan metode input,
 * termasuk rantai penggantian barcode lintas siklus.
 */
class PackageShow extends Component
{
    public Package $package;

    public string $overrideStatus = '';

    public string $overrideReason = '';

    public bool $showOverride = false;

    /** Metode sterilisasi pilihan petugas untuk paket ini (default dari master). */
    public string $methodChoice = '';

    use WithFileUploads;

    public $sterilizationPhotos = [];

    /** @var array<int, array{key: string, label: string, is_present: bool, note: string}> */
    public array $checklist = [];

    public string $checklistFailTarget = '';

    public function mount(Package $package): void
    {
        $this->authorize('view', $package);
        $this->package = $package;

        $this->resetChecklist();
    }

    private function resetChecklist(): void
    {
        $stage = PackageQcStage::forStatus($this->package->status);

        $this->checklist = $stage
            ? collect($stage->items())->map(fn (array $item) => [
                'key' => $item['key'],
                'label' => $item['label'],
                'is_present' => true,
                'note' => '',
            ])->all()
            : [];

        $this->checklistFailTarget = $stage && count($stage->failTargets()) > 0
            ? $stage->failTargets()[0]->value
            : '';
    }

    /**
     * Checklist QC opsional di halaman detail alat — dokumentasi tambahan,
     * BUKAN pengganti Stasiun Scan. Kalau semua item "sesuai", alat otomatis
     * dipindah ke tahap berikutnya. Kalau ada yang "tidak sesuai" (wajib diberi
     * catatan), alat dikembalikan ke tahap sebelumnya yang relevan — atau kalau
     * tidak ada tahap mundur yang relevan di sistem ini, alat tetap di tahap
     * sekarang dan checklist ini jadi catatan untuk ditindaklanjuti manual.
     */
    public function submitChecklist(PackageTransitionService $transitions, DeliveryOrderService $orders): void
    {
        $this->authorize('advanceStage', Package::class);

        $stage = PackageQcStage::forStatus($this->package->status);

        if (! $stage) {
            return;
        }

        $this->validate([
            'checklist.*.note' => ['nullable', 'string', 'max:255'],
        ]);

        $failedItems = collect($this->checklist)->reject(fn (array $row) => $row['is_present']);

        if ($failedItems->isNotEmpty() && $failedItems->contains(fn (array $row) => trim($row['note']) === '')) {
            $this->addError('checklist', 'Item yang ditandai "tidak sesuai" wajib diberi catatan.');

            return;
        }

        $failTargets = $stage->failTargets();

        if ($failedItems->isNotEmpty() && count($failTargets) > 1) {
            $this->validate([
                'checklistFailTarget' => ['required', 'in:'.collect($failTargets)->map(fn (PackageStatus $s) => $s->value)->implode(',')],
            ], [], ['checklistFailTarget' => 'tahap tujuan']);
        }

        $now = now();
        $user = auth()->user();

        foreach ($this->checklist as $row) {
            PackageStageCheck::create([
                'package_id' => $this->package->id,
                'stage' => $stage->value,
                'item_key' => $row['key'],
                'item_label' => $row['label'],
                'is_present' => $row['is_present'],
                'note' => $row['note'] !== '' ? $row['note'] : null,
                'recorded_by_user_id' => $user->id,
                'recorded_at' => $now,
            ]);
        }

        if ($failedItems->isEmpty()) {
            $summary = "Checklist QC {$stage->label()}: semua item sesuai.";
            $target = $stage->passTarget();
        } elseif (count($failTargets) > 0) {
            $names = $failedItems->pluck('label')->implode(', ');
            $summary = "Checklist QC {$stage->label()}: tidak sesuai pada {$names}.";
            $target = count($failTargets) > 1
                ? PackageStatus::from($this->checklistFailTarget)
                : $failTargets[0];
        } else {
            // Tidak ada tahap mundur yang relevan — status tidak berubah, hanya dicatat.
            $this->notifyOriginUnitOfFailedChecklist($stage->label(), $failedItems->pluck('label')->implode(', '));

            session()->flash('status', 'Checklist tersimpan. Ada item tidak sesuai — tahap tidak berubah, tindak lanjuti secara manual.');
            $this->resetChecklist();

            return;
        }

        try {
            $transitions->transition(
                $this->package,
                $target,
                $user,
                \App\Enums\ScanInputMethod::Manual,
                'Checklist QC — '.$stage->label(),
                $summary,
            );
        } catch (InvalidTransitionException|InvalidArgumentException $e) {
            $this->addError('checklist', $e->getMessage());

            return;
        }

        if ($this->package->currentDeliveryOrder) {
            $orders->syncStatus($this->package->currentDeliveryOrder, $user);
        }

        if ($failedItems->isNotEmpty()) {
            $this->notifyOriginUnitOfFailedChecklist($stage->label(), $failedItems->pluck('label')->implode(', '));
        }

        $this->package->refresh();
        $this->resetChecklist();

        session()->flash('status', $failedItems->isEmpty()
            ? "Checklist sesuai — alat dipindah ke \"{$target->label()}\"."
            : "Checklist dicatat — alat dikembalikan ke \"{$target->label()}\" karena ada item tidak sesuai.");
    }

    private function notifyOriginUnitOfFailedChecklist(string $stageLabel, string $failedNames): void
    {
        $this->notifyOriginUnit(
            'Alat tidak lulus uji '.$stageLabel,
            "{$this->package->displayName()} ({$this->package->public_code}) tidak lulus uji {$stageLabel} pada: {$failedNames}. Alat dikembalikan untuk diproses ulang.",
        );
    }

    /** Beri tahu unit pemilik alat — dipakai untuk kejadian yang perlu diketahui unit (hilang/rusak/gagal uji). */
    private function notifyOriginUnit(string $title, string $message): void
    {
        if (! $this->package->origin_unit_id) {
            return;
        }

        $recipients = User::active()->where('unit_id', $this->package->origin_unit_id)->get();

        if ($recipients->isNotEmpty()) {
            Notification::send($recipients, new PackageIssueReported($this->package, $title, $message));
        }
    }

    /** Jalur kegagalan QC yang butuh penilaian petugas CSSD. */
    public function moveTo(string $status, PackageTransitionService $transitions, DeliveryOrderService $orders): void
    {
        $this->authorize('advanceStage', Package::class);

        $target = PackageStatus::from($status);

        // Masuk mesin wajib lewat siklus supaya tanggal steril & recall tercatat.
        if ($target === PackageStatus::Sterilizing) {
            $this->addError('action', 'Masukkan ke mesin lewat Stasiun Scan tahap "Sterilisasi" dengan memilih siklus mesin.');

            return;
        }

        try {
            $transitions->transition(
                $this->package,
                $target,
                auth()->user(),
                \App\Enums\ScanInputMethod::Manual,
                'Tindakan dari halaman detail',
            );
        } catch (InvalidTransitionException|InvalidArgumentException $e) {
            $this->addError('action', $e->getMessage());

            return;
        }

        if ($this->package->currentDeliveryOrder) {
            $orders->syncStatus($this->package->currentDeliveryOrder, auth()->user());
        }

        $this->package->refresh();
        $this->resetChecklist();

        session()->flash('status', "Alat dipindah ke \"{$target->label()}\".");
    }

    public function uploadSterilizationPhotos(): void
    {
        $this->authorize('advanceStage', Package::class);
        $this->validate([
            'sterilizationPhotos.*' => ['image', 'max:5120']
        ]);

        $existing = $this->package->sterilization_photos ? json_decode($this->package->sterilization_photos, true) : [];
        
        foreach ($this->sterilizationPhotos as $photo) {
            $existing[] = $photo->store('sterilization', 'public');
        }

        $this->package->update([
            'sterilization_photos' => json_encode($existing)
        ]);

        $this->reset('sterilizationPhotos');
        session()->flash('status', 'Foto dokumentasi sterilisasi berhasil diunggah.');
    }

    /** Koreksi Admin — boleh melompati alur, tapi alasannya wajib dan tercatat. */
    public function applyOverride(PackageTransitionService $transitions, DeliveryOrderService $orders): void
    {
        $this->authorize('override', Package::class);

        $this->validate([
            'overrideStatus' => ['required'],
            'overrideReason' => ['required', 'string', 'min:5', 'max:500'],
        ], [], [
            'overrideStatus' => 'status tujuan',
            'overrideReason' => 'alasan koreksi',
        ]);

        $target = PackageStatus::from($this->overrideStatus);

        try {
            $transitions->adminOverride(
                $this->package,
                $target,
                auth()->user(),
                $this->overrideReason,
            );
        } catch (InvalidArgumentException $e) {
            $this->addError('overrideReason', $e->getMessage());

            return;
        }

        // Tanpa ini, status order tetap "Sedang Diproses"/"Selesai" seolah tidak
        // terjadi apa-apa — order harus ikut menandakan ada alat bermasalah.
        if ($this->package->currentDeliveryOrder) {
            $orders->syncStatus($this->package->currentDeliveryOrder, auth()->user());
        }

        if (in_array($target, [PackageStatus::Lost, PackageStatus::Retired], true)) {
            $this->notifyOriginUnit(
                $target === PackageStatus::Lost ? 'Alat dinyatakan hilang' : 'Alat ditandai tidak dipakai lagi',
                "{$this->package->displayName()} ({$this->package->public_code}) ditandai \"{$target->label()}\". Alasan: {$this->overrideReason}",
            );
        }

        $this->showOverride = false;
        $this->reset(['overrideStatus', 'overrideReason']);
        $this->package->refresh();
        $this->resetChecklist();

        session()->flash('status', 'Koreksi tersimpan dan tercatat pada jejak audit.');
    }

    public function changeMethod(PackageTransitionService $transitions): void
    {
        $this->authorize('advanceStage', Package::class);
        $this->validate(['methodChoice' => ['required', \Illuminate\Validation\Rule::enum(SterilizationMethod::class)]], [], ['methodChoice' => 'metode']);

        try {
            $transitions->changeSterilizationMethod($this->package, SterilizationMethod::from($this->methodChoice), auth()->user());
        } catch (InvalidArgumentException $e) {
            $this->addError('methodChoice', $e->getMessage());

            return;
        }

        $this->package->refresh();
        session()->flash('status', "Metode sterilisasi paket diganti ke {$this->package->sterilization_method->label()}.");
    }

    public function render(QrCodeService $qr)
    {
        $this->package->load([
            'instrumentSet', 'item', 'originUnit', 'currentDeliveryOrder',
            'events.actor', 'supersededBy.newPackage', 'supersedes.oldPackage',
            'stageChecks.recordedBy', 'sterilizationCycle.sterilizer',
        ]);

        $methodEditable = in_array($this->package->status, [
            PackageStatus::CleanPendingPack, PackageStatus::Packaging, PackageStatus::AwaitingCycle,
        ], true);

        if ($this->methodChoice === '') {
            $this->methodChoice = $this->package->effectiveSterilizationMethod()->value;
        }

        $user = auth()->user();

        return view('livewire.shared.package-show', [
            'qrSvg' => $qr->svg($this->package->public_code, 150),
            'lineage' => $this->package->lineage(),
            'canAdvance' => $user->can('advanceStage', Package::class),
            'canOverride' => $user->can('override', Package::class),
            'nextOptions' => array_values(array_filter(
                $this->package->status->allowedNext(),
                fn (PackageStatus $s) => $s !== PackageStatus::Sterilizing,
            )),
            'effectiveMethod' => $this->package->effectiveSterilizationMethod(),
            'methodEditable' => $methodEditable,
            'methodOptions' => SterilizationMethod::options(),
            'overrideOptions' => PackageStatus::cases(),
            'qcStage' => PackageQcStage::forStatus($this->package->status),
            'checkedHistoryGroups' => $this->package->stageChecks->groupBy('recorded_at'),
        ]);
    }
}
