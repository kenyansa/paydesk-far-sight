<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Schema hardening approved by the user after Phase 1 (additions to spec §4):
 *
 *  1. payments.amount must be positive (CHECK constraint).
 *  2. otp_challenges.public_id: random UUID returned to clients as challenge_id,
 *     so challenges cannot be enumerated by guessing sequential ids.
 *  3. users.phone is unique: payer history is looked up by phone, so two
 *     accounts must never share a number.
 *  4. audit_logs and ledger_entries are append-only in the database itself:
 *     triggers reject UPDATE and DELETE, whatever code path tries it.
 *     audit_logs.actor_id becomes ON DELETE RESTRICT, because SET NULL would be
 *     an UPDATE the trigger rejects (so users with audit history can't be deleted).
 */
return new class extends Migration
{
    public function up(): void
    {
        // 1. Positive payment amounts (whole KES).
        DB::statement('ALTER TABLE payments ADD CONSTRAINT payments_amount_positive CHECK (amount > 0)');

        // 2. Unguessable public id for OTP challenges. Filled for existing rows, then required.
        Schema::table('otp_challenges', function (Blueprint $table) {
            $table->uuid('public_id')->nullable()->after('id');
        });
        DB::statement('UPDATE otp_challenges SET public_id = gen_random_uuid() WHERE public_id IS NULL');
        Schema::table('otp_challenges', function (Blueprint $table) {
            $table->uuid('public_id')->nullable(false)->unique()->change();
        });

        // 3. One account per phone number (replaces the plain index).
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['phone']);
            $table->unique('phone');
        });

        // 4. Database-enforced append-only tables.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION reject_append_only_change() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION '% is append-only: % is not allowed', TG_TABLE_NAME, TG_OP
                    USING ERRCODE = 'restrict_violation';
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER audit_logs_append_only
                BEFORE UPDATE OR DELETE ON audit_logs
                FOR EACH ROW EXECUTE FUNCTION reject_append_only_change();

            CREATE TRIGGER ledger_entries_append_only
                BEFORE UPDATE OR DELETE ON ledger_entries
                FOR EACH ROW EXECUTE FUNCTION reject_append_only_change();
        SQL);

        Schema::table('audit_logs', function (Blueprint $table) {
            $table->dropForeign(['actor_id']);
            $table->foreign('actor_id')->references('id')->on('users')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->dropForeign(['actor_id']);
            $table->foreign('actor_id')->references('id')->on('users')->nullOnDelete();
        });

        DB::unprepared(<<<'SQL'
            DROP TRIGGER IF EXISTS ledger_entries_append_only ON ledger_entries;
            DROP TRIGGER IF EXISTS audit_logs_append_only ON audit_logs;
            DROP FUNCTION IF EXISTS reject_append_only_change();
        SQL);

        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['phone']);
            $table->index('phone');
        });

        Schema::table('otp_challenges', function (Blueprint $table) {
            $table->dropColumn('public_id');
        });

        DB::statement('ALTER TABLE payments DROP CONSTRAINT payments_amount_positive');
    }
};
