<?php

namespace App\Modules\Merchants\Policies;

use App\Models\Merchant;
use App\Models\User;
use App\Modules\Auth\Enums\UserRole;

/**
 * Who may see or act on a merchant. Merchants only ever reach their own
 * record; admins can see and review every merchant.
 */
class MerchantPolicy
{
    public function view(User $user, Merchant $merchant): bool
    {
        return $user->hasRole(UserRole::Admin) || $this->owns($user, $merchant);
    }

    /** Edit profile, upload/delete KYC documents, submit for review. */
    public function update(User $user, Merchant $merchant): bool
    {
        return $user->hasRole(UserRole::Merchant) && $this->owns($user, $merchant);
    }

    /** KYC decisions, approve, reject, suspend. */
    public function review(User $user, Merchant $merchant): bool
    {
        return $user->hasRole(UserRole::Admin);
    }

    private function owns(User $user, Merchant $merchant): bool
    {
        return $merchant->user_id === $user->id;
    }
}
