<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Older reports keep a null hash and never count as duplicates.
     */
    public function up(): void
    {
        Schema::table('reports', function (Blueprint $table) {
            $table->char('content_hash', 64)->nullable()->after('description');
            $table->index(['reporter_id', 'content_hash']);
        });
    }

    public function down(): void
    {
        Schema::table('reports', function (Blueprint $table) {
            $table->dropIndex(['reporter_id', 'content_hash']);
            $table->dropColumn('content_hash');
        });
    }
};
