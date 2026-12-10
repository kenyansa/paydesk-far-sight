<?php

namespace App\Modules\Auth\Services;

use App\Models\OtpChallenge;
use App\Models\User;
use App\Modules\Auth\Enums\OtpPurpose;
use App\Modules\Auth\Mail\OtpCodeMail;
use App\Modules\Notifications\MailNotifier;
use App\Support\ApiException;
use App\Support\DemoAccounts;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Issues and checks one-time passwords (login and email verification).
 *
 * Rules (CLAUDE.md): 6 digits, only the hash is stored, valid for 5 minutes,
 * at most 5 attempts per challenge, single use. The code itself only ever
 * leaves the server in the queued email; clients get the challenge's random
 * public_id (challenge_id).
 *
 * Exception: in demo mode (config paydesk.demo) the shared demo accounts have
 * no real inbox, so their code is not emailed but kept for this request only
 * and handed back through demoCode() for the API to return. It is never stored.
 * Bound as a scoped singleton so the controller reads the code from the same
 * instance that issued it.
 */
class OtpService
{
    /** @var array<string, string> challenge public_id → plain code, demo accounts only */
    private array $demoCodes = [];

    public function __construct(
        private readonly MailNotifier $notifier,
        private readonly DemoAccounts $demo,
    ) {}

    /**
     * Create a challenge for the user and email them the code.
     * Any earlier open challenge with the same purpose is closed, so only the
     * most recent code works.
     */
    public function issue(User $user, OtpPurpose $purpose): OtpChallenge
    {
        $code = $this->generateCode();

        $challenge = DB::transaction(function () use ($user, $purpose, $code) {
            $this->closeOpenChallenges($user, $purpose);

            return OtpChallenge::create([
                'user_id' => $user->id,
                'code_hash' => Hash::make($code),
                'purpose' => $purpose,
                'expires_at' => now()->addMinutes((int) config('paydesk.auth.otp_ttl_minutes')),
            ]);
        });

        if ($this->demo->isDemo($user)) {
            $this->demoCodes[$challenge->public_id] = $code;
        } else {
            $this->deliver($user, $purpose, $code);
        }

        return $challenge;
    }

    /**
     * Check a code against a challenge. On success the challenge is consumed
     * and returned (with its user). Every wrong code counts as an attempt,
     * and the attempt is committed before the error is thrown.
     *
     * @throws ApiException otp_invalid_challenge | otp_expired | otp_locked | otp_invalid
     */
    public function verify(string $challengeId, string $code, OtpPurpose $purpose): OtpChallenge
    {
        $maxAttempts = (int) config('paydesk.auth.otp_max_attempts');

        // The transaction returns either the consumed challenge or the error to
        // throw, so a failed attempt is saved rather than rolled back.
        $result = DB::transaction(function () use ($challengeId, $code, $purpose, $maxAttempts) {
            // Row lock: two parallel guesses cannot both slip under the attempt limit.
            $challenge = OtpChallenge::query()
                ->where('public_id', $challengeId)
                ->where('purpose', $purpose)
                ->lockForUpdate()
                ->first();

            if ($challenge === null || $challenge->consumed_at !== null) {
                return new ApiException(__('This code is no longer valid. Request a new one.'), 'otp_invalid_challenge', 422);
            }

            if ($challenge->expires_at->isPast()) {
                return new ApiException(__('This code has expired. Request a new one.'), 'otp_expired', 422);
            }

            if ($challenge->attempts >= $maxAttempts) {
                return new ApiException(__('Too many wrong codes. Request a new one.'), 'otp_locked', 429);
            }

            if (! Hash::check($code, $challenge->code_hash)) {
                $challenge->increment('attempts');
                $left = $maxAttempts - $challenge->attempts;

                return $left > 0
                    ? new ApiException(trans_choice('{1} Incorrect code. :count attempt left.|[2,*] Incorrect code. :count attempts left.', $left), 'otp_invalid', 422)
                    : new ApiException(__('Too many wrong codes. Request a new one.'), 'otp_locked', 429);
            }

            $challenge->forceFill(['consumed_at' => now()])->save();

            return $challenge;
        });

        if ($result instanceof ApiException) {
            throw $result;
        }

        return $result->load('user');
    }

    /**
     * Replace a still-open challenge with a fresh one (new code, new id).
     * Works on expired or locked challenges too: that is what resend is for.
     */
    public function resend(string $challengeId): OtpChallenge
    {
        $challenge = OtpChallenge::query()
            ->with('user')
            ->where('public_id', $challengeId)
            ->whereNull('consumed_at')
            ->first();

        if ($challenge === null) {
            throw new ApiException(__('This code is no longer valid. Sign in again.'), 'otp_invalid_challenge', 422);
        }

        return $this->issue($challenge->user, $challenge->purpose);
    }

    /** The plain code of a challenge issued in this request to a demo account, else null. */
    public function demoCode(OtpChallenge $challenge): ?string
    {
        return $this->demoCodes[$challenge->public_id] ?? null;
    }

    /** Six digits from a CSPRNG, zero-padded ("004213" is valid). */
    private function generateCode(): string
    {
        return str_pad((string) random_int(0, 999_999), 6, '0', STR_PAD_LEFT);
    }

    private function closeOpenChallenges(User $user, OtpPurpose $purpose): void
    {
        OtpChallenge::query()
            ->where('user_id', $user->id)
            ->where('purpose', $purpose)
            ->whereNull('consumed_at')
            ->update(['consumed_at' => now()]);
    }

    /** Queue the email; the notifications_log row never holds the code. */
    private function deliver(User $user, OtpPurpose $purpose, string $code): void
    {
        $this->notifier->send($user, new OtpCodeMail($code, $purpose), 'otp_'.$purpose->value);
    }
}
