<?php

namespace App\Modules\Auth\Mail;

use App\Modules\Auth\Enums\OtpPurpose;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * The email carrying a one-time code (login or email verification).
 * Queued, and sent in the user's locale (en/sw, strings in lang/*.json).
 */
class OtpCodeMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly string $code,
        public readonly OtpPurpose $purpose,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->purpose === OtpPurpose::Login
                ? __('Your PayDesk sign-in code')
                : __('Verify your PayDesk email'),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.otp',
            text: 'mail.otp-text',
            with: [
                'code' => $this->code,
                'minutes' => (int) config('paydesk.auth.otp_ttl_minutes'),
                'intro' => $this->purpose === OtpPurpose::Login
                    ? __('Use this code to finish signing in to PayDesk.')
                    : __('Use this code to verify your email address.'),
            ],
        );
    }
}
