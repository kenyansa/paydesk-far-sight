<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * KYC documents (spec §4). file_path points into the private `kyc` disk;
 * files are only ever served through signed, short-lived URLs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kyc_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('merchant_id')->constrained()->cascadeOnDelete();
            $table->enum('doc_type', ['business_cert', 'kra_pin', 'national_id', 'auth_letter', 'entity_id']);
            $table->string('file_path');
            $table->string('original_name');
            $table->string('mime');
            $table->unsignedBigInteger('size'); // bytes
            $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending');
            $table->text('verification_note')->nullable(); // simulated check result
            $table->text('reject_reason')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kyc_documents');
    }
};
