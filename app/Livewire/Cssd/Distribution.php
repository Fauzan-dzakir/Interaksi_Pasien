<?php

namespace App\Livewire\Cssd;

use App\Enums\DeliveryMethod;
use App\Enums\PackageStatus;
use App\Models\Package;
use App\Models\Pickup;
use App\Models\Unit;
use App\Services\PackageTransitionService;
use App\Services\PickupService;
use InvalidArgumentException;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Menyerahkan alat steril dari gudang kembali ke unit — mencakup dua jalur
 * pada alur: diambil sendiri oleh unit, atau "Dikirim Langsung" oleh CSSD.
 */
class Distribution extends Component
{
    use WithPagination;

    #[Url(as: 'unit', keep: false)]
    public string $unitId = '';

    /** @var array<int, int> */
    public array $selected = [];

    public string $method = 'direct_delivery';

    public string $receiverName = '';

    public string $notes = '';

    /** Pencarian nomor serah terima (PU-...) di Riwayat Distribusi — dipakai saat menelusuri notifikasi. */
    #[Url(as: 'q', keep: false)]
    public string $historySearch = '';

    public function updatedHistorySearch(): void
    {
        $this->resetPage();
    }

    public function updatedUnitId(): void
    {
        $this->selected = [];
    }

    public function toggleAll(): void
    {
        $available = $this->availablePackages()->pluck('id')->all();

        $this->selected = count($this->selected) === count($available) ? [] : $available;
    }

    public function dispatchItems(PickupService $service): void
    {
        $this->authorize('advanceStage', Package::class);

        $this->validate([
            'unitId' => ['required', 'exists:units,id'],
            'selected' => ['required', 'array', 'min:1'],
            'method' => ['required', 'in:'.implode(',', array_keys(DeliveryMethod::selectableOptions()))],
            'receiverName' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], [
            'unitId.required' => 'Pilih unit tujuan terlebih dahulu.',
            'selected.required' => 'Pilih minimal satu alat untuk diserahkan.',
        ]);

        try {
            $pickup = $service->dispatch(
                staff: auth()->user(),
                unitId: (int) $this->unitId,
                packageIds: array_map('intval', $this->selected),
                method: DeliveryMethod::from($this->method),
                receiverName: $this->receiverName ?: null,
                notes: $this->notes ?: null,
            );
        } catch (InvalidArgumentException $e) {
            $this->addError('selected', $e->getMessage());

            return;
        }

        $this->reset(['selected', 'receiverName', 'notes']);

        session()->flash('status', "{$pickup->pickup_number} dibuat. Unit sudah diberi notifikasi untuk mengonfirmasi penerimaan.");
    }

    /**
     * Menandai alat yang masa sterilnya sudah lewat agar dikemas & disterilkan
     * ulang — mencegah alat kedaluwarsa terlanjur diserahkan ke unit.
     */
    public function reSterilize(int $packageId, PackageTransitionService $transitions): void
    {
        $this->authorize('advanceStage', Package::class);

        $package = Package::findOrFail($packageId);

        try {
            $transitions->flagExpiredForResterilization($package, auth()->user());
        } catch (InvalidArgumentException $e) {
            $this->addError('resterilize', $e->getMessage());

            return;
        }

        session()->flash('status', "{$package->public_code} dikirim balik untuk sterilisasi ulang.");
    }

    /** Alat yang sudah steril, tersimpan di gudang, dan MASIH berlaku sterilisasinya — siap diserahkan. */
    private function availablePackages()
    {
        if (! $this->unitId) {
            return collect();
        }

        return Package::query()
            ->with(['instrumentSet', 'item', 'currentDeliveryOrder'])
            ->where('origin_unit_id', $this->unitId)
            ->where('status', PackageStatus::InStorage)
            ->where(function ($q) {
                $q->whereNull('sterilization_expired_at')
                    ->orWhere('sterilization_expired_at', '>=', now());
            })
            ->orderBy('public_code')
            ->get();
    }

    /** Alat di gudang yang masa sterilnya sudah lewat — tidak boleh diserahkan sampai disterilkan ulang. */
    private function expiredPackages()
    {
        if (! $this->unitId) {
            return collect();
        }

        return Package::query()
            ->with(['instrumentSet', 'item', 'currentDeliveryOrder'])
            ->where('origin_unit_id', $this->unitId)
            ->where('status', PackageStatus::InStorage)
            ->whereNotNull('sterilization_expired_at')
            ->where('sterilization_expired_at', '<', now())
            ->orderBy('sterilization_expired_at')
            ->get();
    }

    public function render()
    {
        return view('livewire.cssd.distribution', [
            'available' => $this->availablePackages(),
            'expired' => $this->expiredPackages(),
            'unitOptions' => Unit::active()->orderBy('name')->get(['id', 'code', 'name']),
            'methodOptions' => DeliveryMethod::selectableOptions(),
            'pendingPickups' => Pickup::query()
                ->pending()
                ->with(['originUnit', 'dispatchedBy'])
                ->withCount('packages')
                ->latest('dispatched_at')
                ->limit(15)
                ->get(),
            // Riwayat lengkap (menunggu + sudah dikonfirmasi) — dipakai CSSD untuk
            // menelusuri nomor PU-... yang disebut di notifikasi tapi sudah tidak
            // tampil lagi di daftar "Menunggu Konfirmasi" karena sudah dikonfirmasi unit.
            'history' => Pickup::query()
                ->with(['originUnit', 'dispatchedBy', 'confirmedBy'])
                ->withCount('packages')
                ->when($this->historySearch, fn ($q) => $q->where('pickup_number', 'like', '%'.$this->historySearch.'%'))
                ->latest('dispatched_at')
                ->paginate(10, pageName: 'history-page'),
            // Ringkasan alat siap serah per unit (yang masih berlaku sterilisasinya), supaya petugas tahu unit mana yang perlu dilayani.
            'readyPerUnit' => Package::query()
                ->where('status', PackageStatus::InStorage)
                ->where(function ($q) {
                    $q->whereNull('sterilization_expired_at')
                        ->orWhere('sterilization_expired_at', '>=', now());
                })
                ->selectRaw('origin_unit_id, count(*) as total')
                ->groupBy('origin_unit_id')
                ->with('originUnit')
                ->get(),
        ]);
    }
}
