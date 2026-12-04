<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('call_segments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('call_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('position');
            $table->char('speaker', 1);
            $table->unsignedInteger('start_ms');
            $table->unsignedInteger('end_ms');
            $table->text('text');
            $table->index(['call_id', 'position']);
        });

        if (DB::getDriverName() === 'pgsql') {
            // Keyword search over every transcript (ILIKE '%kata%') is served by this trigram index.
            DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm');
            DB::statement('CREATE INDEX call_segments_text_trgm ON call_segments USING gin (text gin_trgm_ops)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('call_segments');
    }
};
