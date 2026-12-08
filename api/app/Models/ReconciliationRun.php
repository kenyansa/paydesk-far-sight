<?php

namespace App\Models;

use App\Modules\Reconciliation\Enums\ReconciliationRunStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One reconciliation pass over a date range. run_by is null for the nightly run. */
#[Fillable(['run_by', 'from_date', 'to_date', 'total_checked', 'total_mismatches', 'status'])]
class ReconciliationRun extends Model
{
    protected function casts(): array
    {
        return [
            'from_date' => 'date',
            'to_date' => 'date',
            'total_checked' => 'integer',
            'total_mismatches' => 'integer',
            'status' => ReconciliationRunStatus::class,
        ];
    }

    public function runner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'run_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(ReconciliationItem::class, 'run_id');
    }
}
