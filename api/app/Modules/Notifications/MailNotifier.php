<?php

namespace App\Modules\Notifications;

use App\Models\NotificationLog;
use App\Models\User;
use App\Modules\Notifications\Enums\NotificationChannel;
use App\Modules\Notifications\Enums\NotificationStatus;
use Illuminate\Contracts\Mail\Mailable;
use Illuminate\Support\Facades\Mail;

/**
 * Queues an email to a user in their own locale and records it in
 * notifications_log. Email is the only channel (no SMS, CLAUDE.md).
 *
 * The mail is queued after the surrounding DB transaction commits, so the
 * worker never sees, or reports on, a change that was rolled back.
 */
class MailNotifier
{
    /**
     * @param  string  $template  short name for the log, e.g. otp_login, kyc_approved
     * @param  array<string, mixed>  $payload  logged as-is: never put secrets (codes, tokens) in it
     */
    public function send(User $user, Mailable $mail, string $template, array $payload = []): void
    {
        $mail->locale($user->locale->value);

        if (method_exists($mail, 'afterCommit')) {
            $mail->afterCommit();
        }

        Mail::to($user)->queue($mail);

        NotificationLog::create([
            'user_id' => $user->id,
            'channel' => NotificationChannel::Mail,
            'template' => $template,
            'status' => NotificationStatus::Queued,
            'payload' => ['to' => $user->email, ...$payload],
        ]);
    }
}
