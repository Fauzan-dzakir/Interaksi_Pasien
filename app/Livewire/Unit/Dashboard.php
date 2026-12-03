<?php

namespace App\Livewire\Unit;

use App\Enums\DeliveryOrderStatus;
use App\Enums\PackageStatus;
use App\Enums\ZoneBucket;
use App\Models\DeliveryOrder;
use App\Models\Package;
use App\Models\Pickup;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Live tracking untuk unit — pengganti kebiasaan menelepon CSSD.
 * Diperbarui otomatis lewat wire:poll, tanpa perlu refresh manual.
 */
class Dashboard extends Component
{
    #[Url(as: 'zona', keep: false)]
    public string $zoneFilter = '';

    #[Url(as: 'status', keep: false)]
    public string $statusFilter = '';

    #[Url(as: 'q', keep: false)]
    public string $search = '';

    public function resetFilters(): void
    {
        $this->reset(['zoneFilter', 'statusFilter', 'search']);
    }

    public function render()
    {
        $unitId = auth()->user()->unit_id;

        $activePackages = Package::query()
            ->forUnit($unitId)
            ->active()
            ->with(['instrumentSet', 'item', 'currentDeliveryOrder'])
            ->orderBy('status_changed_at', 'desc')
            ->get();

        $tracked = collect(ZoneBucket::trackedByUnit())->map(fn (ZoneBucket $zone) => [
            'zone' => $zone,
            'count' => $activePackages->filter(fn (Package $b) => $b->zone() === $zone)->count(),
        ]);

        $filtered = $activePackages
            ->when($this->zoneFilter, fn ($packages) => $packages->filter(fn (Package $b) => $b->zone()->value === $this->zoneFilter))
            ->when($this->statusFilter, fn ($packages) => $packages->filter(fn (Package $b) => $b->status->value === $this->statusFilter))
            ->when($this->search, function ($packages) {
                $term = mb_strtolower(trim($this->search));

                return $packages->filter(
                    fn (Package $b) => str_contains(mb_strtolower($b->public_code), $term)
                        || str_contains(mb_strtolower($b->displayName()), $term)
                );
            });

        return view('livewire.unit.dashboard', [
            'trackedZones' => $tracked,
            'statusOptions' => PackageStatus::options(),
            'packages' => $filtered->take(60),
            'totalActive' => $activePackages->count(),
            'atUnitCount' => $activePackages->filter(fn (Package $b) => $b->zone() === ZoneBucket::AtUnit)->count(),
            'awaitingIntake' => DeliveryOrder::forUnit($unitId)->awaitingIntake()->count(),
            'awaitingConfirm' => Pickup::forUnit($unitId)->pending()->count(),
            // Paket steril di unit yang sudah lewat ED — jangan dipakai, kirim balik ke CSSD.
            'expiredAtUnit' => Package::where('origin_unit_id', $unitId)
                ->whereIn('status', [PackageStatus::PickedUp, PackageStatus::ReadyForPickup])
                ->whereNotNull('sterilization_expired_at')
                ->where('sterilization_expired_at', '<', now())
                ->count(),
            'recentOrders' => DeliveryOrder::forUnit($unitId)
                ->with('originUnit')
                ->whereIn('status', [
                    DeliveryOrderStatus::PendingCssdIntake,
                    DeliveryOrderStatus::IntakeRecorded,
                    DeliveryOrderStatus::Processing,
                    DeliveryOrderStatus::ReadyForDistribution,
                ])
                ->latest('sent_at')
                ->limit(5)
                ->get(),
        ]);
    }
}
