{{-- One-time code email (OtpCodeMail). Kept minimal: inline styles only. --}}
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<body style="font-family: Inter, Arial, sans-serif; color: #111827; padding: 24px;">
    <p>{{ $intro }}</p>
    <p style="font-size: 32px; font-weight: 700; letter-spacing: 8px; margin: 24px 0;">{{ $code }}</p>
    <p>{{ __('The code expires in :minutes minutes.', ['minutes' => $minutes]) }}</p>
    <p style="color: #6b7280;">{{ __("If you didn't request this, you can ignore this email.") }}</p>
</body>
</html>
