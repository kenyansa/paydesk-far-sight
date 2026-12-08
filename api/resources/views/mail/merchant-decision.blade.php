{{-- KYC decision email (MerchantDecisionMail). Inline styles only. --}}
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<body style="font-family: Inter, Arial, sans-serif; color: #0B1F3A; padding: 24px;">
    <p>{{ $body }}</p>
    @if ($reason)
        <p><strong>{{ __('Reason') }}:</strong> {{ $reason }}</p>
    @endif
    <p><a href="{{ $portalUrl }}" style="color: #0E9F6E;">{{ __('Open PayDesk') }}</a></p>
</body>
</html>
