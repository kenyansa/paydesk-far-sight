<?php

namespace App\Modules\Payments\Http;

use App\Models\Payment;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Streams a filtered payment list as CSV (spec 5: GET /payments/export).
 *
 * Rows come from a database cursor and are written as they are read, so a
 * large export never sits in memory. Amounts are whole KES; times are shown
 * in Nairobi time like the portal.
 *
 * Spreadsheet formula injection: a text cell that starts with = + - @ (or a
 * tab/CR) would run as a formula when opened in Excel or Sheets. Such cells
 * get a leading apostrophe. References and descriptions are typed by
 * merchants, so this matters.
 */
final class PaymentCsv
{
    public static function stream(Builder $query, bool $withMerchant, string $filenamePrefix = 'paydesk-payments'): StreamedResponse
    {
        $headers = [
            'Created (EAT)', 'Reference', ...($withMerchant ? ['Merchant'] : []),
            'Payer phone', 'Amount (KES)', 'Status', 'M-Pesa receipt', 'Paid (EAT)', 'Description', 'Failure reason',
        ];
        $filename = $filenamePrefix.'-'.now('Africa/Nairobi')->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($query, $headers, $withMerchant) {
            $out = fopen('php://output', 'w');
            fputcsv($out, $headers, escape: '');

            foreach ($query->cursor() as $payment) {
                /** @var Payment $payment */
                fputcsv($out, array_map(self::cell(...), [
                    self::time($payment->created_at),
                    $payment->reference,
                    ...($withMerchant ? [$payment->merchant?->business_name] : []),
                    $payment->payer_phone,
                    $payment->amount,
                    $payment->status->value,
                    $payment->mpesa_receipt,
                    self::time($payment->paid_at),
                    $payment->description,
                    $payment->failure_reason,
                ]), escape: '');
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Neutralise formula triggers in text cells; numbers pass through. */
    public static function cell(mixed $value): string|int|null
    {
        if (! is_string($value) || $value === '') {
            return $value;
        }

        return in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$value : $value;
    }

    private static function time(?\DateTimeInterface $at): ?string
    {
        return $at === null ? null : CarbonImmutable::instance($at)->timezone('Africa/Nairobi')->format('Y-m-d H:i');
    }
}
