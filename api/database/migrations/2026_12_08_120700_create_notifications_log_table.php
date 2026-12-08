<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Record of every notification sent (spec §4). Receipts are email only for now;
 * `sms` stays in the enum as the spec defines it.
 * Status values are not given by the spec: queued, sent, failed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notifications_log', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->enum('channel', ['mail', 'sms']);
            $table->string('template');
            $table->enum('status', ['queued', 'sent', 'failed']);
            $table->jsonb('payload')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications_log');
    }
};
