{{ $intro }}

KES {{ $amount }}
{{ __('M-Pesa receipt') }}: {{ $s['receipt'] ?? '-' }}
{{ __('Reference') }}: {{ $s['reference'] }}
{{ __('Phone') }}: {{ $s['phone'] }}
{{ __('Date') }}: {{ $s['paid_at'] ?? '-' }}
