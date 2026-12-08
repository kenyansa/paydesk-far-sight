<?php

namespace App\Modules\Merchants\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Tells a merchant the outcome of KYC review: approved, rejected (with the
 * reason) or suspended. Queued; sent in the owner's locale.
 */
class MerchantDecisionMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    /** @param  'approved'|'rejected'|'suspended'  $decision */
    public function __construct(
        public readonly string $businessName,
        public readonly string $decision,
        public readonly ?string $reason = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: match ($this->decision) {
            'approved' => __('Your PayDesk account is approved'),
            'rejected' => __('Your PayDesk KYC needs changes'),
            default => __('Your PayDesk account is suspended'),
        });
    }

    public function content(): Content
    {
        $data = [
            'businessName' => $this->businessName,
            'reason' => $this->reason,
            'portalUrl' => config('paydesk.frontend_url'),
            'body' => match ($this->decision) {
                'approved' => __(':name has passed KYC. You can now collect M-Pesa payments.', ['name' => $this->businessName]),
                'rejected' => __('We could not approve :name yet. Fix the items below and submit again.', ['name' => $this->businessName]),
                default => __(':name has been suspended and cannot collect payments. Contact support for help.', ['name' => $this->businessName]),
            },
        ];

        return new Content(view: 'mail.merchant-decision', text: 'mail.merchant-decision-text', with: $data);
    }
}
