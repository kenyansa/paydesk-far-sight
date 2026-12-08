<?php

namespace App\Modules\Payments\Mail;

use App\Models\Payment;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Payment receipt. Carries a plain summary (not the model) so the queued
 * email shows the payment exactly as it was when it succeeded.
 */
class PaymentReceiptMail extends Mailable implements ShouldQueue
{
    use Queueable;

    /** @param  array{business_name: string, amount: int, receipt: ?string, reference: string, phone: string, paid_at: ?string}  $summary */
    public function __construct(
        public readonly array $summary,
        public readonly bool $forPayer,
    ) {}

    public static function summary(Payment $payment): array
    {
        return [
            'business_name' => $payment->merchant->business_name,
            'amount' => $payment->amount,
            'receipt' => $payment->mpesa_receipt,
            'reference' => $payment->reference,
            'phone' => $payment->payer_phone,
            'paid_at' => $payment->paid_at?->timezone('Africa/Nairobi')->format('d M Y, H:i'),
        ];
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('Payment receipt: KES :amount', ['amount' => number_format($this->summary['amount'])]));
    }

    public function content(): Content
    {
        return new Content(view: 'mail.payment-receipt', text: 'mail.payment-receipt-text', with: [
            's' => $this->summary,
            'amount' => number_format($this->summary['amount']),
            'intro' => $this->forPayer
                ? __('You paid :name.', ['name' => $this->summary['business_name']])
                : __(':name received a payment.', ['name' => $this->summary['business_name']]),
        ]);
    }
}
