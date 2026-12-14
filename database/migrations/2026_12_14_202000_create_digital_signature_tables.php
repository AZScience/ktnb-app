<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('user_digital_signatures')) {
            Schema::create('user_digital_signatures', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->unique();
                $table->string('signer_name');
                $table->string('signer_title')->nullable();
                $table->string('signer_department')->nullable();
                $table->longText('signature_image')->nullable();
                $table->string('pin_hash');
                $table->text('public_key');
                $table->text('private_key_encrypted');
                $table->string('key_fingerprint', 64)->index();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('signed_documents')) {
            Schema::create('signed_documents', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->string('verification_code', 40)->unique();
                $table->string('document_type', 50)->index();
                $table->string('source_id', 120)->nullable()->index();
                $table->string('document_title');
                $table->string('document_date', 20)->nullable();
                $table->text('content_summary')->nullable();
                $table->longText('content_snapshot')->nullable();
                $table->string('content_hash', 64)->index();
                $table->string('original_filename')->nullable();
                $table->json('signatures');
                $table->string('status', 20)->default('valid')->index();
                $table->timestamp('revoked_at')->nullable();
                $table->unsignedBigInteger('revoked_by')->nullable();
                $table->string('revoke_reason')->nullable();
                $table->unsignedBigInteger('created_by')->nullable()->index();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('signed_documents');
        Schema::dropIfExists('user_digital_signatures');
    }
};
