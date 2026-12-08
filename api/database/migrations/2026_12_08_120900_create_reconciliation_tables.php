<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Reconciliation runs and their mismatch items (spec §3.3 and §4).
 * run_by is null for the nightly scheduled run, which has no human actor.
 * Run status values are not given by the spec: running, completed, failed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reconciliation_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('run_by')->nullable()->constrained('users')->nullOnDelete();
            $table->date('from_date');
            $table->date('to_date');
            $table->unsignedInteger('total_checked')->default(0);
            $table->unsignedInteger('total_mismatches')->default(0);
            $table->enum('status', ['running', 'completed', 'failed'])->default('running');
            $table->timestamps();
        });

        Schema::create('reconciliation_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('run_id')->constrained('reconciliation_runs')->cascadeOnDelete();
            $table->foreignId('payment_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('callback_id')->nullable()->constrained('mpesa_callbacks')->nullOnDelete();
            // The five mismatch types from spec §3.3, in order.
            $table->enum('type', [
                'callback_success_payment_not_success',
                'payment_success_no_callback',
                'amount_mismatch',
                'duplicate_receipt',
                'stuck_pending',
            ]);
            $table->jsonb('details')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('resolution_note')->nullable();
            $table->timestamps();

            $table->index(['run_id', 'resolved_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reconciliation_items');
        Schema::dropIfExists('reconciliation_runs');
    }
};
