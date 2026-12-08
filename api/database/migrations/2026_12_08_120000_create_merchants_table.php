<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Merchants (spec §4). One per merchant user. Private businesses fill
 * registration_no/kra_pin; government entities fill entity_code/department.
 * Status machine: draft → submitted → under_review → active | rejected,
 * rejected → submitted on resubmit, plus suspended (admin only).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('merchants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->enum('type', ['private', 'government']);
            $table->string('business_name');
            $table->string('registration_no')->nullable(); // private
            $table->string('kra_pin')->nullable(); // private
            $table->string('entity_code')->nullable(); // government
            $table->string('department')->nullable(); // government
            $table->enum('status', ['draft', 'submitted', 'under_review', 'active', 'rejected', 'suspended'])
                ->default('draft');
            $table->text('rejection_reason')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('shortcode'); // Daraja shortcode (sandbox: 174379)
            $table->timestamps();

            $table->index('status'); // admin KYC queue
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('merchants');
    }
};
