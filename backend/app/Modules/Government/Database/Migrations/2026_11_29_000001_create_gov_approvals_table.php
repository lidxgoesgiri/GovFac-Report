<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One signed approval per report. An approval cannot be revoked, so rows are never updated
     * after the signed document is attached, and never deleted.
     */
    public function up(): void
    {
        Schema::create('gov_approvals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('report_id')->unique()->constrained('reports');
            $table->foreignId('signer_id')->constrained('users');
            $table->string('signer_name', 100);
            $table->string('signer_title', 100);
            $table->string('signature_path');
            // The PDF that was signed, and its SHA-256, so the signed copy can be verified later.
            $table->string('document_path')->nullable();
            $table->char('document_hash', 64)->nullable();
            $table->timestamp('signed_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gov_approvals');
    }
};
