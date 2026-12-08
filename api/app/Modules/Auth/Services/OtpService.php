<?php

namespace App\Modules\Auth\Services;

use App\Models\NotificationLog;
use App\Models\OtpChallenge;
use App\Models\User;
use App\Modules\Auth\Enums\OtpPurpose;
use App\Modules\Auth\Mail\OtpCodeMail;
use App\Modules\Notifications\Enums\NotificationChannel;
use App\Modules\Notifications\Enums\NotificationStatus;
use App\Support\ApiException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;

/**
 * Issues and checks one-time passwords (login and email verification).
 *
 * Rules (CLAUDE.md): 6 digits, only the hash is stored, valid for 5 minutes,
 * at most 5 attempts per challenge, single use. The code itself only ever
 * leaves the server in the queued email; clients get the challenge's random
 * public_id (challenge_id).
 */
class OtpService
{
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

        $this->deliver($user, $purpose, $code);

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
                return new ApiException('This code is no longer valid. Request a new one.', 'otp_invalid_challenge', 422);
            }

            if ($challenge->expires_at->isPast()) {
                return new ApiException('This code has expired. Request a new one.', 'otp_expired', 422);
            }

            if ($challenge->attempts >= $maxAttempts) {
                return new ApiException('Too many wrong codes. Request a new one.', 'otp_locked', 429);
            }

            if (! Hash::check($code, $challenge->code_hash)) {
                $challenge->increment('attempts');
                $left = $maxAttempts - $challenge->attempts;

                return $left > 0
                    ? new ApiException("Incorrect code. {$left} attempt(s) left.", 'otp_invalid', 422)
                    : new ApiException('Too many wrong codes. Request a new one.', 'otp_locked', 429);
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
            throw new ApiException('This code is no longer valid. Sign in again.', 'otp_invalid_challenge', 422);
        }

        return $this->issue($challenge->user, $challenge->purpose);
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

    /**
     * Queue the email and record it in notifications_log. The log never holds
     * the code; email is the only channel (no SMS, CLAUDE.md).
     */
    private function deliver(User $user, OtpPurpose $purpose, string $code): void
    {
        Mail::to($user)->queue(
            (new OtpCodeMail($code, $purpose))->locale($user->locale->value),
        );

        NotificationLog::create([
            'user_id' => $user->id,
            'channel' => NotificationChannel::Mail,
            'template' => 'otp_'.$purpose->value,
            'status' => NotificationStatus::Queued,
            'payload' => ['to' => $user->email],
        ]);
    }
}
