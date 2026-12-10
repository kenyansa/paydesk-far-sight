<?php

namespace App\Modules\Auth\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\OtpChallenge;
use App\Models\User;
use App\Modules\Audit\AuditLogger;
use App\Modules\Auth\Enums\OtpPurpose;
use App\Modules\Auth\Http\Requests\LoginRequest;
use App\Modules\Auth\Http\Requests\RegisterRequest;
use App\Modules\Auth\Http\Requests\VerifyOtpRequest;
use App\Modules\Auth\Http\Resources\UserResource;
use App\Modules\Auth\Services\OtpService;
use App\Modules\Auth\Services\RegistrationService;
use App\Modules\Merchants\Http\Resources\MerchantResource;
use App\Support\ApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

/**
 * Auth endpoints (spec §3.4, §5). Sign-in is two steps:
 *
 *   1. POST /auth/login       email + password → challenge_id (code emailed)
 *   2. POST /auth/verify-otp  challenge_id + code → Sanctum token
 *
 * An account whose email is not verified yet gets an email_verify challenge
 * from step 1 instead (purpose tells the client which screen to show); after
 * POST /auth/verify-email it signs in again.
 */
class AuthController extends Controller
{
    public function __construct(
        private readonly OtpService $otp,
        private readonly AuditLogger $audit,
    ) {}

    /** POST /auth/register → 201 { user, merchant, challenge } */
    public function register(RegisterRequest $request, RegistrationService $registration): JsonResponse
    {
        $result = $registration->register($request->validated());

        return response()->json([
            'user' => new UserResource($result['user']),
            'merchant' => $result['merchant'] ? new MerchantResource($result['merchant']) : null,
            'challenge' => $this->challengePayload($result['challenge']),
        ], 201);
    }

    /** POST /auth/verify-email → { user } */
    public function verifyEmail(VerifyOtpRequest $request): JsonResponse
    {
        $challenge = $this->otp->verify($request->validated('challenge_id'), $request->validated('code'), OtpPurpose::EmailVerify);
        $user = $challenge->user;

        if ($user->email_verified_at === null) {
            $user->forceFill(['email_verified_at' => now()])->save();
            $this->audit->log('auth.email_verified', $user, actor: $user);
        }

        return response()->json(['user' => new UserResource($user)]);
    }

    /** POST /auth/login → { challenge } */
    public function login(LoginRequest $request): JsonResponse
    {
        $user = User::query()->where('email', $request->validated('email'))->first();

        // Always run one hash check so response time doesn't reveal whether the email exists.
        $passwordOk = Hash::check($request->validated('password'), $user->password ?? self::dummyHash());

        if ($user === null || ! $passwordOk) {
            $this->audit->log('auth.login_failed', $user, after: [
                'email' => $request->validated('email'),
                'reason' => $user === null ? 'unknown_email' : 'invalid_password',
            ], actor: $user);

            throw new ApiException(__('Incorrect email or password.'), 'invalid_credentials', 401);
        }

        $purpose = $user->email_verified_at === null ? OtpPurpose::EmailVerify : OtpPurpose::Login;

        return response()->json(['challenge' => $this->challengePayload($this->otp->issue($user, $purpose))]);
    }

    /** POST /auth/verify-otp → { token, user, merchant } */
    public function verifyOtp(VerifyOtpRequest $request): JsonResponse
    {
        try {
            $challenge = $this->otp->verify($request->validated('challenge_id'), $request->validated('code'), OtpPurpose::Login);
        } catch (ApiException $e) {
            $this->auditFailedOtp($request->validated('challenge_id'), $e->errorCode);
            throw $e;
        }

        $user = $challenge->user;
        $expiresAt = now()->addMinutes((int) config('paydesk.auth.token_ttl_minutes'));
        // The role is the token's only ability; EnsureRole checks both.
        $token = $user->createToken('paydesk', [$user->role->value], $expiresAt);

        $this->audit->log('auth.login', $user, after: ['token_id' => $token->accessToken->id], actor: $user);

        return response()->json([
            'token' => $token->plainTextToken,
            'token_expires_at' => $expiresAt->toIso8601String(),
            ...$this->profile($user),
        ]);
    }

    /** POST /auth/resend-otp → { challenge } (old code stops working) */
    public function resendOtp(Request $request): JsonResponse
    {
        $data = $request->validate(['challenge_id' => ['required', 'uuid']]);

        return response()->json(['challenge' => $this->challengePayload($this->otp->resend($data['challenge_id']))]);
    }

    /** POST /auth/logout → 204. Revokes only the token used for this request. */
    public function logout(Request $request): JsonResponse
    {
        $token = $request->user()->currentAccessToken();
        $this->audit->log('auth.logout', $request->user(), after: ['token_id' => $token->id]);
        $token->delete();

        return response()->json(null, 204);
    }

    /**
     * Profile shape shared by verify-otp and GET /me.
     *
     * @return array{user: UserResource, merchant: MerchantResource|null}
     */
    public static function profile(User $user): array
    {
        $merchant = $user->merchant;

        return [
            'user' => new UserResource($user),
            'merchant' => $merchant ? new MerchantResource($merchant) : null,
        ];
    }

    /**
     * What clients see of a challenge: never the numeric id, and the code only
     * for a shared demo account in demo mode (demo_code; see OtpService).
     */
    private function challengePayload(OtpChallenge $challenge): array
    {
        $payload = [
            'challenge_id' => $challenge->public_id,
            'purpose' => $challenge->purpose->value,
            'expires_at' => $challenge->expires_at->toIso8601String(),
        ];

        $demoCode = $this->otp->demoCode($challenge);
        if ($demoCode !== null) {
            $payload['demo_code'] = $demoCode;
        }

        return $payload;
    }

    /** Wrong, expired or locked OTPs count as failed logins in the audit trail. */
    private function auditFailedOtp(string $challengeId, string $reason): void
    {
        $user = OtpChallenge::query()->where('public_id', $challengeId)->first()?->user;

        $this->audit->log('auth.login_failed', $user, after: ['reason' => $reason], actor: $user);
    }

    private static function dummyHash(): string
    {
        static $hash = null;

        return $hash ??= Hash::make('paydesk-timing-equaliser');
    }
}
