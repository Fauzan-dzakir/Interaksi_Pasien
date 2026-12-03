<?php

namespace App\Models;

use App\Enums\PackageType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Deklarasi unit dari katalog: "set X sebanyak N" atau "alat Y sebanyak N".
 * Dipakai untuk alat yang belum punya paket di sistem (mis. order pertama unit).
 * Sama seperti deklarasi paket, ini hanya PEMBANDING untuk hitung fisik CSSD.
 */
#[Fillable(['delivery_order_id', 'package_type', 'instrument_set_id', 'item_id', 'quantity'])]
class DeliveryOrderDeclaredItem extends Model
{
    protected function casts(): array
    {
        return [
            'package_type' => PackageType::class,
            'quantity' => 'integer',
        ];
    }

    public function deliveryOrder(): BelongsTo
    {
        return $this->belongsTo(DeliveryOrder::class);
    }

    public function instrumentSet(): BelongsTo
    {
        return $this->belongsTo(InstrumentSet::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function displayName(): string
    {
        return $this->package_type === PackageType::Set
            ? ($this->instrumentSet?->name ?? 'Set tidak dikenal')
            : ($this->item?->name ?? 'Alat tidak dikenal');
    }
}
