<?php

namespace App\Modules\Merchants\Services;

use App\Models\Merchant;
use App\Models\User;
use App\Modules\Audit\AuditLogger;
use App\Modules\Merchants\Enums\MerchantStatus as S;
use App\Support\ApiException;
use Illuminate\Support\Facades\DB;

/**
 * The only code that changes merchants.status (CLAUDE.md):
 *
 *   draft ──▶ submitted ──▶ under_review ──▶ active
 *                 ▲                     └──▶ rejected ──┐
 *                 └──────── resubmit ───────────────────┘
 *   any status except suspended ──▶ suspended (admin only)
 *
 * Each transition locks the merchant row, checks the move is allowed from
 * the row's *current* status, and writes one audit row. Who may trigger a
 * transition is decided by the caller (policies, role middleware).
 */
class MerchantStateMachine
{
    /** @var array<string, list<S>> from-status => allowed to-statuses */
    private const TRANSITIONS = [
        'draft' => [S::Submitted, S::Suspended],
        'submitted' => [S::UnderReview, S::Suspended],
        'under_review' => [S::Active, S::Rejected, S::Suspended],
        'rejected' => [S::Submitted, S::Suspended],
        'active' => [S::Suspended],
        'suspended' => [],
    ];

    /** Audit action written for each target status. */
    private const AUDIT_ACTIONS = [
        'submitted' => 'kyc.submitted',
        'under_review' => 'kyc.under_review',
        'active' => 'kyc.approved',
        'rejected' => 'kyc.rejected',
        'suspended' => 'merchant.suspended',
    ];

    /** Review fields the state machine may set along with the status. */
    private const ALLOWED_ATTRIBUTES = ['rejection_reason', 'reviewed_by', 'reviewed_at'];

    public function __construct(private readonly AuditLogger $audit) {}

    public static function canTransition(S $from, S $to): bool
    {
        return in_array($to, self::TRANSITIONS[$from->value], true);
    }

    /**
     * @param  User|null  $actor  null for system steps (the verification job)
     * @param  array<string, mixed>  $attributes  any of rejection_reason, reviewed_by, reviewed_at
     * @param  array<string, mixed>  $context  extra detail for the audit row (e.g. a suspension reason)
     *
     * @throws ApiException invalid_transition (409)
     */
    public function transition(Merchant $merchant, S $to, ?User $actor, array $attributes = [], array $context = []): Merchant
    {
        $unknown = array_diff(array_keys($attributes), self::ALLOWED_ATTRIBUTES);
        if ($unknown !== []) {
            throw new \InvalidArgumentException('MerchantStateMachine cannot set: '.implode(', ', $unknown));
        }

        return DB::transaction(function () use ($merchant, $to, $actor, $attributes, $context) {
            // Re-read under a row lock: the caller's copy may be stale.
            $locked = Merchant::query()->lockForUpdate()->findOrFail($merchant->getKey());
            $from = $locked->status;

            if (! self::canTransition($from, $to)) {
                throw new ApiException(
                    __('A merchant cannot move from :from to :to.', ['from' => $from->value, 'to' => $to->value]),
                    'invalid_transition',
                    409,
                );
            }

            $before = ['status' => $from->value, ...$locked->only(array_keys($attributes))];

            $locked->forceFill(['status' => $to, ...$attributes])->save();

            $this->audit->log(self::AUDIT_ACTIONS[$to->value], $locked,
                before: $before,
                after: ['status' => $to->value, ...$this->auditable($attributes), ...$context],
                actor: $actor,
                system: $actor === null,
            );

            // Keep the caller's instance in step with the database.
            $merchant->setRawAttributes($locked->getAttributes(), true);

            return $merchant;
        });
    }

    /** Dates as strings so the audit JSON is stable. */
    private function auditable(array $attributes): array
    {
        return array_map(fn ($v) => $v instanceof \DateTimeInterface ? $v->format(DATE_ATOM) : $v, $attributes);
    }
}
