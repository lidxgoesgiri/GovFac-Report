<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('call_action_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('call_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('position');
            $table->text('description');
            $table->timestamp('done_at')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('call_sync_states', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->text('value');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('call_sync_states');
        Schema::dropIfExists('call_action_items');
    }
};
