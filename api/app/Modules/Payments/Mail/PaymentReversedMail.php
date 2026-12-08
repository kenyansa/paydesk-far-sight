<?php

namespace App\Modules\Payments\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Tells the merchant a payment was reversed by an administrator, and why. */
class PaymentReversedMail extends Mailable implements ShouldQueue
{
    use Queueable;

    /** @param  array{business_name: string, amount: int, receipt: ?string, reference: string, phone: string, paid_at: ?string}  $summary */
    public function __construct(
        public readonly array $summary,
        public readonly string $reason,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('Payment reversed: KES :amount', ['amount' => number_format($this->summary['amount'])]));
    }

    public function content(): Content
    {
        return new Content(view: 'mail.payment-reversed', text: 'mail.payment-reversed-text', with: [
            's' => $this->summary,
            'amount' => number_format($this->summary['amount']),
            'reason' => $this->reason,
        ]);
    }
}
