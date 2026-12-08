<?php

namespace App\Modules\Auth\Services;

use App\Models\Merchant;
use App\Models\OtpChallenge;
use App\Models\User;
use App\Modules\Audit\AuditLogger;
use App\Modules\Auth\Enums\Locale;
use App\Modules\Auth\Enums\OtpPurpose;
use App\Modules\Auth\Enums\UserRole;
use App\Modules\Merchants\Enums\MerchantType;
use Illuminate\Support\Facades\DB;

/**
 * Creates accounts (spec §3.1): a merchant user plus its merchant in `draft`,
 * or a payer user. Writes a `user.registered` audit row and emails an
 * email-verification code.
 */
class RegistrationService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly OtpService $otp,
    ) {}

    /**
     * @param  array<string, mixed>  $data  validated RegisterRequest input
     * @return array{user: User, merchant: Merchant|null, challenge: OtpChallenge}
     */
    public function register(array $data): array
    {
        $isPayer = $data['type'] === 'payer';

        [$user, $merchant] = DB::transaction(function () use ($data, $isPayer) {
            $user = new User([
                'name' => $data['name'],
                'email' => $data['email'],
                'phone' => $data['phone'],
                'password' => $data['password'],
                'locale' => $data['locale'] ?? Locale::En->value,
            ]);
            // role is not mass-assignable: it comes from the registration path, never raw input.
            $user->role = $isPayer ? UserRole::Payer : UserRole::Merchant;
            $user->save();

            $merchant = null;
            if (! $isPayer) {
                $merchant = $user->merchant()->create([
                    'type' => MerchantType::from($data['type']),
                    'business_name' => $data['business_name'],
                    'registration_no' => $data['registration_no'] ?? null,
                    'kra_pin' => $data['kra_pin'] ?? null,
                    'entity_code' => $data['entity_code'] ?? null,
                    'department' => $data['department'] ?? null,
                    'shortcode' => (string) config('services.mpesa.shortcode'),
                ]);
                // status comes from the column default (draft); reload to see it.
                $merchant->refresh();
            }

            $this->audit->log('user.registered', $user, after: [
                'role' => $user->role->value,
                'email' => $user->email,
                'merchant_id' => $merchant?->id,
                'merchant_type' => $merchant?->type->value,
                'merchant_status' => $merchant?->status->value,
            ], actor: $user);

            return [$user, $merchant];
        });

        // Outside the transaction: the mail job must only see committed rows.
        $challenge = $this->otp->issue($user, OtpPurpose::EmailVerify);

        return ['user' => $user, 'merchant' => $merchant, 'challenge' => $challenge];
    }
}
