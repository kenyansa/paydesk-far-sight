<?php

namespace App\Modules\Payments\Services;

use App\Models\Payment;
use App\Models\User;
use App\Modules\Auth\Enums\UserRole;
use App\Modules\Notifications\MailNotifier;
use App\Modules\Payments\Mail\PaymentReceiptMail;

/**
 * Receipt emails for successful payments (email only, no SMS): one to the
 * merchant owner, and one to the payer if a payer account has that phone.
 * Queued after the payment's transaction commits.
 */
class PaymentNotifier
{
    public function __construct(private readonly MailNotifier $mail) {}

    public function receipt(Payment $payment): void
    {
        $payment->loadMissing('merchant.user');
        $payload = ['payment_id' => $payment->id, 'receipt' => $payment->mpesa_receipt];

        $this->mail->send($payment->merchant->user,
            new PaymentReceiptMail(PaymentReceiptMail::summary($payment), forPayer: false), 'payment_receipt', $payload);

        $payer = User::query()->where('phone', $payment->payer_phone)->where('role', UserRole::Payer)->first();
        if ($payer !== null) {
            $this->mail->send($payer,
                new PaymentReceiptMail(PaymentReceiptMail::summary($payment), forPayer: true), 'payment_receipt', $payload);
        }
    }
}
