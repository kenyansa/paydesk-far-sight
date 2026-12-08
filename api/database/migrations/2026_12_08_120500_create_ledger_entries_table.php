<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Merchant ledger (spec §4). APPEND-ONLY: rows are never updated or deleted.
 * A successful payment writes one credit; a reversal writes one reversal entry.
 * The unique (payment_id, type) pair stops a payment being credited twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ledger_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('merchant_id')->constrained()->restrictOnDelete();
            $table->foreignId('payment_id')->constrained()->restrictOnDelete();
            $table->enum('type', ['credit', 'reversal']);
            $table->bigInteger('amount'); // KES, whole units
            $table->bigInteger('balance_after'); // KES, whole units
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['payment_id', 'type']);
            $table->index(['merchant_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ledger_entries');
    }
};
