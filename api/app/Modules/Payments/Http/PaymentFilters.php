<?php

namespace App\Modules\Payments\Http;

use App\Modules\Payments\Enums\PaymentStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * List filters shared by GET /payments, GET /admin/payments and the CSV
 * exports: status, from, to (inclusive Nairobi calendar days, like every
 * date the UI shows), q (reference, phone or receipt), merchant_id (admin
 * only), plus page/per_page.
 */
final class PaymentFilters
{
    /** @return array<string, mixed> validated filters */
    public static function validate(Request $request, bool $admin = false): array
    {
        return $request->validate([
            'status' => ['sometimes', Rule::in(PaymentStatus::values())],
            'from' => ['sometimes', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:from'],
            'q' => ['sometimes', 'string', 'max:100'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
            ...($admin ? ['merchant_id' => ['sometimes', 'integer']] : []),
        ]);
    }

    public static function apply(Builder $query, array $filters): Builder
    {
        return $query
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($filters['from'] ?? null, fn ($q, $from) => $q->where('created_at', '>=', self::dayStart($from)))
            ->when($filters['to'] ?? null, fn ($q, $to) => $q->where('created_at', '<', self::dayStart($to)->addDay()))
            ->when($filters['merchant_id'] ?? null, fn ($q, $id) => $q->where('merchant_id', $id))
            ->when($filters['q'] ?? null, function ($q, $term) {
                $like = '%'.addcslashes($term, '%_\\').'%';
                $q->where(fn ($w) => $w->where('reference', 'ilike', $like)
                    ->orWhere('payer_phone', 'like', $like)
                    ->orWhere('mpesa_receipt', 'ilike', $like));
            })
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }

    /** Start of a Nairobi calendar day, in UTC (the database's time zone). */
    public static function dayStart(string $date): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('Y-m-d H:i:s', $date.' 00:00:00', 'Africa/Nairobi')->utc();
    }
}
