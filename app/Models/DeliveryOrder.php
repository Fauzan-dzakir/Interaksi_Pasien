<?php

namespace App\Models;

use App\Enums\DeliveryOrderStatus;
use App\Enums\HandoverMethod;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'order_number', 'origin_unit_id', 'submitted_by_user_id', 'handover_method',
    'courier_name', 'sent_at', 'box_count', 'is_cito', 'needed_at', 'pickup_location', 'notes', 'photos',
    'status', 'intake_recorded_at', 'intake_recorded_by_user_id',
])]
class DeliveryOrder extends Model
{
    protected function casts(): array
    {
        return [
            'status' => DeliveryOrderStatus::class,
            'handover_method' => HandoverMethod::class,
            'sent_at' => 'datetime',
            'intake_recorded_at' => 'datetime',
            'is_cito' => 'boolean',
            'needed_at' => 'datetime',
        ];
    }

    public function originUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'origin_unit_id');
    }

    public function submittedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by_user_id');
    }

    public function intakeRecordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'intake_recorded_by_user_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(DeliveryOrderLine::class);
    }

    public function packages(): HasMany
    {
        return $this->hasMany(Package::class, 'current_delivery_order_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(DeliveryOrderEvent::class)->orderBy('occurred_at');
    }

    /**
     * Alat yang DIDEKLARASIKAN unit saat membuat order ini (dipilih dari alat
     * yang sudah ditandai dipakai) — rujukan pembanding saja, BUKAN pendataan
     * resmi. Pendataan resmi tetap dilakukan CSSD secara independen lewat
     * recordIntake(), yang membuat paket/barcode baru sendiri.
     */
    public function declaredPackages(): BelongsToMany
    {
        return $this->belongsToMany(Package::class, 'delivery_order_declared_packages');
    }

    /** Deklarasi unit dari katalog (set/alat + jumlah) — untuk alat yang belum punya paket di sistem. */
    public function declaredItems(): HasMany
    {
        return $this->hasMany(DeliveryOrderDeclaredItem::class);
    }

    public function isPickedUpByCssd(): bool
    {
        return $this->handover_method === HandoverMethod::CssdPickup;
    }

    /**
     * Label status untuk ditampilkan. Selama belum didata, labelnya mengikuti
     * cara serah ("Menunggu Dijemput CSSD" / "Menunggu Diantar ke CSSD") supaya
     * unit dan CSSD tahu siapa yang harus bergerak.
     */
    public function statusLabel(): string
    {
        if ($this->status === DeliveryOrderStatus::PendingCssdIntake && $this->handover_method) {
            return $this->handover_method->pendingLabel();
        }

        return $this->status->label();
    }

    /** Rincian alat baru terbuka untuk unit setelah CSSD menyimpan pendataan. */
    public function detailVisibleToUnit(): bool
    {
        return $this->status->detailVisibleToUnit();
    }

    public function scopeForUnit(Builder $query, int $unitId): void
    {
        $query->where('origin_unit_id', $unitId);
    }

    public function getStatusSummaryAttribute(): array
    {
        if (! $this->relationLoaded('packages')) {
            $this->load('packages');
        }

        $summary = [];
        foreach ($this->packages as $package) {
            $label = $package->status->label();
            if (!isset($summary[$label])) {
                $summary[$label] = 0;
            }
            $summary[$label]++;
        }

        return $summary;
    }

    public function scopeOpen(Builder $query): void
    {
        $query->whereNotIn('status', [
            DeliveryOrderStatus::Completed->value,
            DeliveryOrderStatus::Cancelled->value,
        ]);
    }

    public function scopeAwaitingIntake(Builder $query): void
    {
        $query->where('status', DeliveryOrderStatus::PendingCssdIntake);
    }
}
