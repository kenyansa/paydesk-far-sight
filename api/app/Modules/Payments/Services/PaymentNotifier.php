<?php

namespace App\Modules\Payments\Services;

use App\Models\Payment;
use App\Models\User;
use App\Modules\Auth\Enums\UserRole;
use App\Modules\Notifications\MailNotifier;
use App\Modules\Payments\Mail\PaymentReceiptMail;
use App\Modules\Payments\Mail\PaymentReversedMail;

/**
 * Payment emails (email only, no SMS), queued after the transaction commits:
 * - receipt: to the merchant owner, and to the payer if a payer account has that phone;
 * - reversal: to the merchant owner, with the admin's reason.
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

    public function reversed(Payment $payment, string $reason): void
    {
        $payment->loadMissing('merchant.user');

        $this->mail->send($payment->merchant->user,
            new PaymentReversedMail(PaymentReceiptMail::summary($payment), $reason),
            'payment_reversed', ['payment_id' => $payment->id, 'receipt' => $payment->mpesa_receipt]);
    }
}
