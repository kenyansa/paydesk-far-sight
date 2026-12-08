<?php

namespace App\Modules\Audit\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Modules\Audit\EntityTypes;
use App\Modules\Audit\Http\Resources\AuditLogResource;
use App\Modules\Payments\Http\PaymentFilters;
use App\Support\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * GET /admin/audit-logs (role:admin), newest first. Filters:
 *  actor_id, action (exact, or a prefix ending in "." such as "payment."),
 *  entity_type (payment, merchant, …) + entity_id, from/to (Nairobi days).
 * Also returns the distinct action names, for the filter dropdown.
 */
class AuditLogController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate([
            'actor_id' => ['sometimes', 'integer'],
            'action' => ['sometimes', 'string', 'max:100'],
            'entity_type' => ['sometimes', Rule::in(array_keys(EntityTypes::MAP))],
            'entity_id' => ['sometimes', 'integer', 'required_with:entity_type'],
            'from' => ['sometimes', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:from'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);

        $page = AuditLog::query()
            ->with('actor')
            ->when($data['actor_id'] ?? null, fn ($q, $id) => $q->where('actor_id', $id))
            ->when($data['action'] ?? null, fn ($q, $action) => str_ends_with($action, '.')
                ? $q->where('action', 'like', addcslashes($action, '%_\\').'%')
                : $q->where('action', $action))
            ->when($data['entity_type'] ?? null, fn ($q, $type) => $q->where('entity_type', EntityTypes::toClass($type)))
            ->when($data['entity_id'] ?? null, fn ($q, $id) => $q->where('entity_id', $id))
            ->when($data['from'] ?? null, fn ($q, $from) => $q->where('created_at', '>=', PaymentFilters::dayStart($from)))
            ->when($data['to'] ?? null, fn ($q, $to) => $q->where('created_at', '<', PaymentFilters::dayStart($to)->addDay()))
            ->orderByDesc('id')
            ->paginate($data['per_page'] ?? 25);

        $response = Pagination::json($page, AuditLogResource::class);
        $body = $response->getData(true);
        $body['actions'] = AuditLog::query()->distinct()->orderBy('action')->pluck('action');

        return response()->json($body);
    }
}
