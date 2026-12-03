<?php

namespace App\Livewire\Unit;

use App\Exceptions\InvalidTransitionException;
use App\Models\Package;
use App\Services\PickupService;
use App\Services\PublicCodeGenerator;
use Livewire\Component;

/**
 * Scan label paket saat diantar CSSD ke unit. Satu scan = satu paket diterima.
 * Serah terima PU-... dan status order ikut diperbarui (lihat
 * PickupService::confirmPackageReceipt), jadi tidak perlu lagi menekan
 * "Diterima" di kotak masuk untuk paket yang sudah discan.
 */
class ReceiptScan extends Component
{
    public string $code = '';

    public string $feedback = '';

    public string $feedbackType = '';

    public function scan(PickupService $pickups): void
    {
        $code = PublicCodeGenerator::normalize($this->code);
        $this->code = '';

        if ($code === '') {
            return;
        }

        $package = Package::where('public_code', $code)->first();

        if (! $package) {
            $this->flash('error', "Kode label {$code} tidak ditemukan.");

            return;
        }

        if ($package->origin_unit_id !== auth()->user()->unit_id) {
            $this->flash('error', "Kode label {$code} bukan milik unit Anda.");

            return;
        }

        try {
            $changed = $pickups->confirmPackageReceipt($package, auth()->user());
        } catch (InvalidTransitionException $e) {
            $this->flash('error', $e->getMessage());

            return;
        }

        $this->flash(
            $changed ? 'success' : 'info',
            $changed
                ? "{$package->displayName()} telah dikonfirmasi diterima di unit."
                : "{$code} sudah berstatus diterima."
        );
    }

    private function flash(string $type, string $message): void
    {
        $this->feedbackType = $type;
        $this->feedback = $message;
        $this->dispatch('toast', type: $type, message: $message);
    }

    public function render()
    {
        return view('livewire.unit.receipt-scan');
    }
}
