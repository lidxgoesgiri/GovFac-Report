<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('call_action_items', function (Blueprint $table) {
            $table->foreignId('done_by')->nullable()->after('done_at')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('call_action_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('done_by');
        });
    }
};
