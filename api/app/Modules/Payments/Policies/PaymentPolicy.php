<?php

namespace App\Modules\Payments\Policies;

use App\Models\Payment;
use App\Models\User;
use App\Modules\Auth\Enums\UserRole;
use Illuminate\Auth\Access\Response;

/**
 * Merchants reach only their own payments; admins reach all. Another
 * merchant's payment answers 404, not 403, so ids cannot be probed.
 * (Payers see payments by phone number: PayerController scopes those.)
 */
class PaymentPolicy
{
    public function view(User $user, Payment $payment): Response
    {
        return $user->hasRole(UserRole::Admin) || $this->owns($user, $payment)
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function retry(User $user, Payment $payment): Response
    {
        return $user->hasRole(UserRole::Merchant) && $this->owns($user, $payment)
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    private function owns(User $user, Payment $payment): bool
    {
        return $user->merchant !== null && $payment->merchant_id === $user->merchant->id;
    }
}
