{{-- Payment reversal notice (PaymentReversedMail). Inline styles only. --}}
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<body style="font-family: Inter, Arial, sans-serif; color: #0B1F3A; padding: 24px;">
    <p>{{ __('A payment to :name was reversed by a PayDesk administrator. The amount has been deducted from your balance.', ['name' => $s['business_name']]) }}</p>
    <p style="font-size: 28px; font-weight: 700; margin: 16px 0;">KES {{ $amount }}</p>
    <table style="border-collapse: collapse; font-variant-numeric: tabular-nums;">
        <tr><td style="padding: 4px 16px 4px 0; color: #6b7280;">{{ __('Reason') }}</td><td>{{ $reason }}</td></tr>
        <tr><td style="padding: 4px 16px 4px 0; color: #6b7280;">{{ __('M-Pesa receipt') }}</td><td>{{ $s['receipt'] ?? '-' }}</td></tr>
        <tr><td style="padding: 4px 16px 4px 0; color: #6b7280;">{{ __('Reference') }}</td><td>{{ $s['reference'] }}</td></tr>
        <tr><td style="padding: 4px 16px 4px 0; color: #6b7280;">{{ __('Phone') }}</td><td>{{ $s['phone'] }}</td></tr>
    </table>
</body>
</html>
