<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Users of every role. Spec §4 lists merchant|admin; `payer` was added for the
 * mobile app (approved decision, see CLAUDE.md).
 *
 * The API authenticates with Sanctum tokens, so the default
 * password_reset_tokens table is not created. The sessions table, for hosts
 * without Redis, is added by 2026_12_10_120000_create_sessions_table.
 *
 * Enum values are written out here rather than read from the PHP enums, so this
 * migration keeps describing the schema it created even if an enum changes later.
 * On pgsql, enum() becomes a varchar with a CHECK constraint.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('phone', 12); // 2547XXXXXXXX
            $table->string('password'); // hashed
            $table->enum('role', ['merchant', 'admin', 'payer']);
            $table->timestamp('email_verified_at')->nullable();
            $table->enum('locale', ['en', 'sw'])->default('en');
            $table->timestamps();

            // Payer history is looked up by phone (/pay/history).
            $table->index('phone');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('users');
    }
};
