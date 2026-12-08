<?php

namespace App\Modules\Payments\Enums;

/**
 * Payment lifecycle (spec §3.2):
 *   initiated → pending → success | failed | cancelled | timeout
 *   success → reversed (admin action or reversal callback)
 *
 * Terminal states never move backwards, except success → reversed.
 * Transitions themselves are enforced by PaymentStateMachine (Phase 4).
 */
enum PaymentStatus: string
{
    case Initiated = 'initiated';
    case Pending = 'pending';
    case Success = 'success';
    case Failed = 'failed';
    case Cancelled = 'cancelled';
    case Timeout = 'timeout';
    case Reversed = 'reversed';

    /** True once the payment has a final outcome (callbacks for it are then ignored). */
    public function isTerminal(): bool
    {
        return ! in_array($this, [self::Initiated, self::Pending], true);
    }

    /**
     * All backing values, e.g. for validation rules.
     *
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
