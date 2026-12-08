<?php

namespace App\Modules\Audit\Http\Resources;

use App\Models\AuditLog;
use App\Modules\Audit\EntityTypes;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin AuditLog */
class AuditLogResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'action' => $this->action,
            'actor' => $this->actor
                ? ['id' => $this->actor->id, 'name' => $this->actor->name, 'email' => $this->actor->email, 'role' => $this->actor->role->value]
                : null,
            'entity_type' => EntityTypes::toName($this->entity_type),
            'entity_id' => $this->entity_id,
            'before' => $this->before,
            'after' => $this->after,
            'ip' => $this->ip,
            'user_agent' => $this->user_agent,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
