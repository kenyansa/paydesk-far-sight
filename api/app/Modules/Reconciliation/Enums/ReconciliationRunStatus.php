<?php

namespace App\Modules\Reconciliation\Enums;

/**
 * Lifecycle of a reconciliation run.
 */
enum ReconciliationRunStatus: string
{
    case Running = 'running';
    case Completed = 'completed';
    case Failed = 'failed';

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
