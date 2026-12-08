<?php

namespace App\Modules\Audit;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * The one way feature code writes to the audit trail.
 *
 * Rows are append-only (AppendOnly trait + Postgres triggers). Each row records
 * who did what to which entity, a before/after snapshot, and the request's IP
 * and user agent. Snapshots are scrubbed of secrets before they are stored.
 *
 *   $audit->log('kyc.approved', $merchant, before: ['status' => 'under_review'], after: ['status' => 'active']);
 *
 * Action names are dotted: <area>.<event>, e.g. auth.login, auth.login_failed,
 * user.registered, kyc.approved, payment.created.
 */
class AuditLogger
{
    /** Keys whose values never reach the audit trail, at any depth. */
    private const REDACTED_KEYS = [
        'password', 'password_confirmation', 'code', 'code_hash', 'otp', 'token',
        'remember_token', 'secret', 'passkey', 'consumer_secret',
    ];

    public function __construct(
        private readonly AuthFactory $auth,
        private readonly Request $request,
    ) {}

    /**
     * @param  Model|null  $entity  the record acted on (stored as entity_type + entity_id)
     * @param  array<string, mixed>|null  $before  state before the change
     * @param  array<string, mixed>|null  $after  state after the change, or event details
     * @param  User|null  $actor  defaults to the authenticated user
     * @param  bool  $system  a system step (queue job, scheduler): recorded with no actor,
     *                        even if a user happens to be signed in (e.g. a sync queue)
     */
    public function log(
        string $action,
        ?Model $entity = null,
        ?array $before = null,
        ?array $after = null,
        ?User $actor = null,
        bool $system = false,
    ): AuditLog {
        $actor = $system ? null : ($actor ?? $this->currentUser());

        // Queue jobs and console commands have no real client request to record.
        $hasClient = ! app()->runningInConsole() || app()->runningUnitTests();

        return AuditLog::create([
            'actor_id' => $actor?->getKey(),
            'action' => $action,
            'entity_type' => $entity ? $entity->getMorphClass() : null,
            'entity_id' => $entity?->getKey(),
            'before' => $before === null ? null : $this->redact($before),
            'after' => $after === null ? null : $this->redact($after),
            'ip' => $hasClient ? $this->request->ip() : null,
            'user_agent' => $hasClient ? $this->request->userAgent() : null,
        ]);
    }

    private function currentUser(): ?User
    {
        $user = $this->auth->guard('sanctum')->user();

        return $user instanceof User ? $user : null;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function redact(array $data): array
    {
        foreach ($data as $key => $value) {
            if (is_string($key) && in_array(strtolower($key), self::REDACTED_KEYS, true)) {
                $data[$key] = '[redacted]';
            } elseif (is_array($value)) {
                $data[$key] = $this->redact($value);
            }
        }

        return $data;
    }
}
