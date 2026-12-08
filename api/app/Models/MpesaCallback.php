<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * A raw Daraja STK callback, stored as received before any processing.
 * processed_at / processing_error are filled in by ProcessMpesaCallback.
 */
#[Fillable(['checkout_request_id', 'result_code', 'payload', 'payload_hash'])]
class MpesaCallback extends Model
{
    protected function casts(): array
    {
        return [
            'result_code' => 'integer',
            'payload' => 'array',
            'processed_at' => 'datetime',
        ];
    }
}
