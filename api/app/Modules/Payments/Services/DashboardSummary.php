<?php

namespace App\Modules\Payments\Services;

use App\Models\Merchant;
use App\Modules\Payments\Enums\PaymentStatus;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Read-only numbers for the merchant dashboard (spec §5 GET /dashboard/summary).
 *
 * "Days" are Kenyan calendar days (Africa/Nairobi), since that is what a
 * merchant means by "today". Collections count `success` payments by when
 * they were paid; reversed payments are not collections. Status counts and
 * the success rate cover payments created in the last 30 days.
 */
class DashboardSummary
{
    private const TZ = 'Africa/Nairobi';

    /** Statuses with a final outcome, used as the success-rate denominator. */
    private const DECIDED = ['success', 'failed', 'cancelled', 'timeout'];

    public function for(Merchant $merchant): array
    {
        $today = now(self::TZ)->startOfDay();

        $counts = $merchant->payments()
            ->where('created_at', '>=', $today->copy()->subDays(29)->utc())
            ->selectRaw('status, count(*) as n')
            ->groupBy('status')
            ->pluck('n', 'status')
            ->map(fn ($n) => (int) $n);

        $statusCounts = collect(PaymentStatus::values())->mapWithKeys(fn ($s) => [$s => $counts[$s] ?? 0]);
        $decided = $statusCounts->only(self::DECIDED)->sum();

        return [
            'currency' => 'KES',
            'totals' => [
                'today' => $this->collected($merchant, $today),
                'last_7_days' => $this->collected($merchant, $today->copy()->subDays(6)),
                'last_30_days' => $this->collected($merchant, $today->copy()->subDays(29)),
            ],
            // Percentage of decided payments that succeeded; null when nothing was decided yet.
            'success_rate' => $decided > 0 ? round($statusCounts['success'] / $decided * 100, 1) : null,
            'status_counts' => $statusCounts->all(),
            // Waiting right now, whatever their age (the "Pending" KPI).
            'open_count' => $merchant->payments()
                ->whereIn('status', [PaymentStatus::Initiated, PaymentStatus::Pending])->count(),
            'daily' => $this->daily($merchant, $today, 14),
        ];
    }

    /** @return array{amount: int, count: int} */
    private function collected(Merchant $merchant, Carbon $fromLocal): array
    {
        $row = $merchant->payments()
            ->where('status', PaymentStatus::Success)
            ->where('paid_at', '>=', $fromLocal->copy()->utc())
            ->selectRaw('coalesce(sum(amount), 0) as amount, count(*) as count')
            ->first();

        return ['amount' => (int) $row->amount, 'count' => (int) $row->count];
    }

    /** @return list<array{date: string, amount: int, count: int}> oldest first, zero-filled */
    private function daily(Merchant $merchant, Carbon $todayLocal, int $days): array
    {
        $from = $todayLocal->copy()->subDays($days - 1);
        // paid_at is stored as UTC without a zone: tag it as UTC, then read it in Nairobi time.
        $localDay = "date((paid_at at time zone 'UTC') at time zone '".self::TZ."')";

        $rows = $merchant->payments()
            ->where('status', PaymentStatus::Success)
            ->where('paid_at', '>=', $from->copy()->utc())
            ->selectRaw("{$localDay} as day, sum(amount) as amount, count(*) as count")
            ->groupBy(DB::raw($localDay))
            ->get()
            ->keyBy(fn ($r) => Carbon::parse($r->day)->toDateString());

        return collect(range(0, $days - 1))->map(function ($i) use ($from, $rows) {
            $date = $from->copy()->addDays($i)->toDateString();
            $row = $rows->get($date);

            return ['date' => $date, 'amount' => (int) ($row->amount ?? 0), 'count' => (int) ($row->count ?? 0)];
        })->all();
    }
}
