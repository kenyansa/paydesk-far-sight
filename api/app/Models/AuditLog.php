<?php

namespace App\Models;

use App\Models\Concerns\AppendOnly;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Audit trail entry. APPEND-ONLY (see AppendOnly). Written through the
 * AuditLogger service (Phase 2), not created directly by feature code.
 */
#[Fillable(['actor_id', 'action', 'entity_type', 'entity_id', 'before', 'after', 'ip', 'user_agent'])]
class AuditLog extends Model
{
    use AppendOnly;

    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'before' => 'array',
            'after' => 'array',
        ];
    }

    /** Null for system actions (queue jobs, scheduler, callbacks). */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
