<?php

namespace App\Livewire\Shared;

use App\Enums\DeliveryOrderStatus;
use App\Enums\PackageStatus;
use App\Enums\ScanStation;
use App\Enums\UserRole;
use App\Support\Glossary;
use Livewire\Component;

/**
 * Panduan penggunaan dalam aplikasi — supaya tiap peran tidak perlu bertanya
 * manual/WA tim IT untuk hal-hal dasar alur kerja sistem ini.
 *
 * Unit & CSSD hanya melihat panduan perannya sendiri. Admin melihat semua,
 * karena Admin yang biasanya melatih staf baru.
 */
class Guide extends Component
{
    public function render()
    {
        $role = auth()->user()->role;

        return view('livewire.shared.guide', [
            'sections' => match ($role) {
                UserRole::Admin => ['admin', 'cssd', 'unit'],
                UserRole::CssdStaff => ['cssd'],
                default => ['unit'],
            },
            'glossary' => Glossary::groups(),
            'packageStatuses' => collect(PackageStatus::cases())
                ->map(fn (PackageStatus $s) => ['status' => $s, 'note' => Glossary::packageStatusNotes()[$s->value] ?? '']),
            'orderStatuses' => collect(DeliveryOrderStatus::cases())
                ->map(fn (DeliveryOrderStatus $s) => ['status' => $s, 'note' => Glossary::orderStatusNotes()[$s->value] ?? '']),
            'stations' => ScanStation::cases(),
        ]);
    }
}
