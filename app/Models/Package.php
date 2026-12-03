<?php

namespace App\Models;

use App\Enums\DeliveryOrderStatus;
use App\Enums\PackageType;
use App\Enums\PackageStatus;
use App\Enums\SterilizationMethod;
use App\Enums\ZoneBucket;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'public_code', 'package_type', 'instrument_set_id', 'item_id', 'quantity',
    'status', 'status_changed_at', 'sterilization_method', 'sterilization_cycle_id', 'sterilized_at', 'sterilization_expired_at', 'assembled_photo_path',
    'origin_unit_id', 'current_delivery_order_id', 'delivery_order_line_id',
])]
class Package extends Model
{
    protected function casts(): array
    {
        return [
            'package_type' => PackageType::class,
            'status' => PackageStatus::class,
            'sterilization_method' => SterilizationMethod::class,
            'sterilization_expired_at' => 'datetime',
            'sterilized_at' => 'datetime',
            'status_changed_at' => 'datetime',
        ];
    }

    public function instrumentSet(): BelongsTo
    {
        return $this->belongsTo(InstrumentSet::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function originUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'origin_unit_id');
    }

    public function currentDeliveryOrder(): BelongsTo
    {
        return $this->belongsTo(DeliveryOrder::class, 'current_delivery_order_id');
    }

    public function deliveryOrderLine(): BelongsTo
    {
        return $this->belongsTo(DeliveryOrderLine::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(PackageEvent::class)->orderBy('occurred_at')->orderBy('id');
    }

    /** Riwayat checklist QC per tahap — dokumentasi tambahan, lihat PackageQcStage. */
    public function stageChecks(): HasMany
    {
        return $this->hasMany(PackageStageCheck::class)->orderBy('recorded_at')->orderBy('id');
    }

    /** Tanda dipakai/belum per alat anggota set — dipakai unit di halaman Buat Order. */
    public function usageMarks(): HasMany
    {
        return $this->hasMany(PackageUsageMark::class);
    }

    public function pickups()
    {
        return $this->belongsToMany(Pickup::class, 'pickup_items')->withTimestamps();
    }

    public function sterilizationCycle(): BelongsTo
    {
        return $this->belongsTo(SterilizationCycle::class);
    }

    /**
     * Metode sterilisasi yang berlaku: pilihan petugas untuk paket ini kalau
     * sudah ditetapkan, kalau belum default dari master alat/set, terakhir
     * Autoclave (metode paling umum di CSSD).
     */
    public function effectiveSterilizationMethod(): SterilizationMethod
    {
        return $this->sterilization_method
            ?? $this->item?->sterilization_method
            ?? $this->instrumentSet?->sterilization_method
            ?? SterilizationMethod::Autoclave;
    }

    /** Lewat tanggal kedaluwarsa steril — tidak boleh diantar ke unit atau dipakai. */
    public function isSterileExpired(): bool
    {
        return $this->sterilization_expired_at !== null && $this->sterilization_expired_at->isPast();
    }

    /** Order-order yang mendeklarasikan paket ini sebagai isi kiriman balik ke CSSD. */
    public function declaredInOrders(): BelongsToMany
    {
        return $this->belongsToMany(DeliveryOrder::class, 'delivery_order_declared_packages');
    }

    /**
     * Paket yang belum dideklarasikan di order lain yang masih menunggu
     * pendataan — supaya satu paket tidak bisa ikut dua order sekaligus.
     */
    public function scopeNotDeclaredInPendingOrder(Builder $query): void
    {
        $query->whereDoesntHave('declaredInOrders', fn (Builder $q) => $q->where('status', DeliveryOrderStatus::PendingCssdIntake));
    }

    /** Tautan ke barcode penerus (jika paket ini sudah diganti). */
    public function supersededBy(): HasOne
    {
        return $this->hasOne(PackageSupersession::class, 'old_package_id');
    }

    /** Barcode-barcode lama yang digantikan oleh paket ini. */
    public function supersedes(): HasMany
    {
        return $this->hasMany(PackageSupersession::class, 'new_package_id');
    }

    public function zone(): ZoneBucket
    {
        return $this->status->zone();
    }

    public function displayName(): string
    {
        return $this->package_type === PackageType::Set
            ? ($this->instrumentSet?->name ?? '(set terhapus)')
            : ($this->item?->name ?? '(alat terhapus)');
    }

    public function displayQuantity(): string
    {
        return $this->package_type === PackageType::Set
            ? '1 set'
            : $this->quantity.' pcs';
    }

    /**
     * Menelusuri seluruh rantai penggantian barcode ke belakang — dipakai saat
     * audit untuk melihat riwayat satu alat fisik lintas beberapa siklus.
     *
     * @return \Illuminate\Support\Collection<int, self>
     */
    public function lineage(): \Illuminate\Support\Collection
    {
        $chain = collect([$this]);
        $current = $this;

        // Batas 50 untuk berjaga-jaga dari data melingkar akibat koreksi manual.
        for ($i = 0; $i < 50; $i++) {
            $previous = self::whereHas('supersededBy', fn ($q) => $q->where('new_package_id', $current->id))->first();

            if (! $previous) {
                break;
            }

            $chain->prepend($previous);
            $current = $previous;
        }

        return $chain;
    }

    public function scopeActive(Builder $query): void
    {
        $query->whereIn('status', collect(PackageStatus::cases())
            ->filter(fn (PackageStatus $s) => $s->isActive())
            ->map(fn (PackageStatus $s) => $s->value)
            ->all());
    }

    public function scopeInZone(Builder $query, ZoneBucket $zone): void
    {
        $query->whereIn('status', collect($zone->statuses())
            ->map(fn (PackageStatus $s) => $s->value)
            ->all());
    }

    public function scopeForUnit(Builder $query, int $unitId): void
    {
        $query->where('origin_unit_id', $unitId);
    }
}
