<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Payments (spec §4). Amounts are whole KES in a bigint: never floats.
 * Status machine: initiated → pending → success | failed | cancelled | timeout;
 * terminal states never move backwards, except success → reversed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('merchant_id')->constrained()->restrictOnDelete();
            $table->string('reference'); // merchant's own reference
            $table->string('description')->nullable();
            $table->bigInteger('amount'); // KES, whole units
            $table->string('payer_phone', 12); // 2547XXXXXXXX
            $table->enum('channel', ['mpesa', 'card'])->default('mpesa'); // card = mocked
            $table->enum('status', ['initiated', 'pending', 'success', 'failed', 'cancelled', 'timeout', 'reversed'])
                ->default('initiated');
            $table->string('merchant_request_id')->nullable();
            $table->string('checkout_request_id')->nullable()->unique();
            $table->string('mpesa_receipt')->nullable()->unique();
            $table->integer('result_code')->nullable();
            $table->string('failure_reason')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->string('idempotency_key');
            $table->timestamps();

            // Same key may be reused by different merchants, never by one merchant.
            $table->unique(['merchant_id', 'idempotency_key']);
            // Merchant transaction lists and dashboards.
            $table->index(['merchant_id', 'status', 'created_at']);
            // Timeout sweeper: pending payments past expires_at.
            $table->index(['status', 'expires_at']);
            // Payer history (/pay/history) is scoped by phone.
            $table->index(['payer_phone', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
