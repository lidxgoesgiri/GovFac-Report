<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('calls', function (Blueprint $table) {
            $table->foreignId('report_id')->nullable()->unique()->after('processed_at')->constrained('reports')->nullOnDelete();
            $table->foreignId('converted_by')->nullable()->after('report_id')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('calls', function (Blueprint $table) {
            $table->dropConstrainedForeignId('converted_by');
            $table->dropConstrainedForeignId('report_id');
        });
    }
};
