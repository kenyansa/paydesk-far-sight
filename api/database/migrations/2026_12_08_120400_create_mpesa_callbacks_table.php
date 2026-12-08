<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Raw Daraja STK callbacks (spec §4), stored before any processing so nothing
 * Safaricom sends is ever lost. payload_hash is unique, so a retried callback
 * (same checkout_request_id + result_code) is stored only once.
 * Reconciliation compares these rows against payments and the ledger.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mpesa_callbacks', function (Blueprint $table) {
            $table->id();
            // Nullable so a malformed callback is still recorded for inspection.
            $table->string('checkout_request_id')->nullable()->index();
            $table->integer('result_code')->nullable();
            $table->jsonb('payload');
            $table->string('payload_hash')->unique();
            $table->timestamp('processed_at')->nullable();
            $table->text('processing_error')->nullable();
            $table->timestamps();
        });

        // Reconciliation filters inside the payload (receipt number, amount).
        DB::statement('CREATE INDEX mpesa_callbacks_payload_gin ON mpesa_callbacks USING GIN (payload jsonb_path_ops)');
    }

    public function down(): void
    {
        Schema::dropIfExists('mpesa_callbacks');
    }
};
