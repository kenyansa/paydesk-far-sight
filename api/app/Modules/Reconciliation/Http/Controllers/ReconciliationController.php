<?php

namespace App\Modules\Reconciliation\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\ReconciliationItem;
use App\Models\ReconciliationRun;
use App\Modules\Reconciliation\Http\Resources\ReconciliationItemResource;
use App\Modules\Reconciliation\Http\Resources\ReconciliationRunResource;
use App\Modules\Reconciliation\Services\ReconciliationService;
use App\Support\Pagination;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Admin reconciliation (spec 3.3, role:admin). */
class ReconciliationController extends Controller
{
    public function __construct(private readonly ReconciliationService $reconciliation) {}

    /** GET /admin/reconciliation/runs: history, newest first. */
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['per_page' => ['sometimes', 'integer', 'min:1', 'max:100']]);

        $page = $this->withCounts(ReconciliationRun::query())
            ->with('runner')
            ->orderByDesc('id')
            ->paginate($data['per_page'] ?? 20);

        return Pagination::json($page, ReconciliationRunResource::class);
    }

    /** POST /admin/reconciliation/runs { from, to }: run now and return the result (201). */
    public function store(Request $request): JsonResponse
    {
        $today = CarbonImmutable::now('Africa/Nairobi')->toDateString();
        $data = $request->validate([
            'from' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$today],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from', 'before_or_equal:'.$today],
        ], [
            'from.before_or_equal' => __('The range cannot start in the future.'),
            'to.before_or_equal' => __('The range cannot end in the future.'),
        ]);

        $maxDays = (int) config('paydesk.reconciliation.max_range_days');
        $days = CarbonImmutable::parse($data['from'])->diffInDays(CarbonImmutable::parse($data['to'])) + 1;
        if ($days > $maxDays) {
            throw ValidationException::withMessages(['to' => [__('A run can cover at most :days days.', ['days' => $maxDays])]]);
        }

        $run = $this->reconciliation->run($data['from'], $data['to'], $request->user());

        return response()->json(['data' => $this->detail($run)], 201);
    }

    /** GET /admin/reconciliation/runs/{run}?status=open|resolved: the run and its items. */
    public function show(Request $request, ReconciliationRun $run): JsonResponse
    {
        $data = $request->validate(['status' => ['sometimes', 'in:open,resolved']]);

        return response()->json(['data' => $this->detail($run, $data['status'] ?? null)]);
    }

    /** POST /admin/reconciliation/items/{item}/resolve { note } */
    public function resolve(Request $request, ReconciliationItem $item): JsonResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:1000']]);

        $item = $this->reconciliation->resolve($item, trim($data['note']), $request->user());

        return response()->json([
            'data' => (new ReconciliationItemResource($item->load(['payment.merchant', 'resolver'])))->resolve($request),
        ]);
    }

    private function detail(ReconciliationRun $run, ?string $status = null): array
    {
        $run = $this->withCounts(ReconciliationRun::query())->with('runner')->findOrFail($run->id);

        $items = $run->items()
            ->with(['payment.merchant', 'resolver'])
            ->when($status === 'open', fn ($q) => $q->whereNull('resolved_at'))
            ->when($status === 'resolved', fn ($q) => $q->whereNotNull('resolved_at'))
            ->orderBy('type')
            ->orderBy('id')
            ->get();

        return [
            ...(new ReconciliationRunResource($run))->resolve(),
            'by_type' => $run->items()->selectRaw('type, count(*) as count')->groupBy('type')
                ->pluck('count', 'type')->map(fn ($n) => (int) $n),
            'items' => ReconciliationItemResource::collection($items)->resolve(),
        ];
    }

    private function withCounts(Builder $query): Builder
    {
        return $query
            ->withCount(['items as open_items_count' => fn ($q) => $q->whereNull('resolved_at')])
            ->addSelect(['mismatched_payments_count' => ReconciliationItem::query()
                ->selectRaw('count(distinct payment_id)')
                ->whereColumn('run_id', 'reconciliation_runs.id')]);
    }
}
