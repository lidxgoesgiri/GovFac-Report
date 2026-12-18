<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('calls', function (Blueprint $table) {
            $table->string('category', 32)->nullable()->index()->after('summary');
            $table->string('suggested_title', 200)->nullable()->after('category');
            $table->json('suggested_tags')->nullable()->after('suggested_title');
        });

        Schema::table('call_segments', function (Blueprint $table) {
            $table->string('speaker', 16)->change();
        });
    }

    public function down(): void
    {
        Schema::table('calls', function (Blueprint $table) {
            $table->dropIndex(['category']);
            $table->dropColumn(['category', 'suggested_title', 'suggested_tags']);
        });

        Schema::table('call_segments', function (Blueprint $table) {
            $table->char('speaker', 1)->change();
        });
    }
};
