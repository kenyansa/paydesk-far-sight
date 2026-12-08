<?php

namespace App\Models\Concerns;

use LogicException;

/**
 * Makes an Eloquent model insert-only: any attempt to update or delete a row
 * through the model throws. Used by AuditLog and LedgerEntry, which CLAUDE.md
 * requires to be append-only. Corrections are made by writing new rows
 * (e.g. a ledger reversal entry), never by editing old ones.
 */
trait AppendOnly
{
    protected static function bootAppendOnly(): void
    {
        static::updating(function (self $model): never {
            throw new LogicException(class_basename($model).' rows are append-only and cannot be updated.');
        });

        static::deleting(function (self $model): never {
            throw new LogicException(class_basename($model).' rows are append-only and cannot be deleted.');
        });
    }
}
