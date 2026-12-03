<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['package_id', 'stage', 'item_key', 'item_label', 'is_present', 'note', 'recorded_by_user_id', 'recorded_at'])]
class PackageStageCheck extends Model
{
    protected function casts(): array
    {
        return [
            'is_present' => 'boolean',
            'recorded_at' => 'datetime',
        ];
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(Package::class);
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by_user_id');
    }
}
