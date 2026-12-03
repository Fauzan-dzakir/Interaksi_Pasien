<?php

namespace App\Models;

use App\Enums\SterilizationMethod;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Mesin sterilisasi fisik di CSSD (mis. "Autoclave 1"). Tidak dihapus, hanya dinonaktifkan. */
#[Fillable(['name', 'method', 'is_active'])]
class Sterilizer extends Model
{
    protected function casts(): array
    {
        return [
            'method' => SterilizationMethod::class,
            'is_active' => 'boolean',
        ];
    }

    public function cycles(): HasMany
    {
        return $this->hasMany(SterilizationCycle::class);
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }
}
