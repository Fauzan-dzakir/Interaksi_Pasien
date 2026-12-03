<?php

namespace App\Models;

use App\Enums\CycleResult;
use App\Enums\SterilizationMethod;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Satu siklus mesin sterilisasi ("load"): satu kali mesin dijalankan berisi
 * beberapa paket. Kolomnya mengikuti lembar pencatatan manual CSSD.
 */
#[Fillable([
    'cycle_number', 'sterilizer_id', 'method', 'operator_user_id', 'started_at', 'finished_at',
    'temperature_c', 'pressure_bar', 'exposure_minutes',
    'chemical_indicator_pass', 'biological_indicator_pass', 'result', 'notes',
])]
class SterilizationCycle extends Model
{
    protected function casts(): array
    {
        return [
            'method' => SterilizationMethod::class,
            'result' => CycleResult::class,
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'chemical_indicator_pass' => 'boolean',
            'biological_indicator_pass' => 'boolean',
        ];
    }

    public function sterilizer(): BelongsTo
    {
        return $this->belongsTo(Sterilizer::class);
    }

    public function operator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'operator_user_id');
    }

    public function packages(): HasMany
    {
        return $this->hasMany(Package::class);
    }

    public function scopeRunning(Builder $query): void
    {
        $query->where('result', CycleResult::Running);
    }

    public function isRunning(): bool
    {
        return $this->result === CycleResult::Running;
    }
}
