{{ __('A payment to :name was reversed by a PayDesk administrator. The amount has been deducted from your balance.', ['name' => $s['business_name']]) }}

KES {{ $amount }}
{{ __('Reason') }}: {{ $reason }}
{{ __('M-Pesa receipt') }}: {{ $s['receipt'] ?? '-' }}
{{ __('Reference') }}: {{ $s['reference'] }}
{{ __('Phone') }}: {{ $s['phone'] }}
