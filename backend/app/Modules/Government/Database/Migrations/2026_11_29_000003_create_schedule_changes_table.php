<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The audit log of schedule adjustments. Append-only: rows are never updated or deleted.
     */
    public function up(): void
    {
        Schema::create('schedule_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('schedule_id')->constrained('schedules');
            $table->date('old_start_date');
            $table->date('old_target_end_date');
            $table->date('new_start_date');
            $table->date('new_target_end_date');
            $table->text('reason');
            $table->foreignId('changed_by')->constrained('users');
            $table->timestamp('created_at')->nullable()->useCurrent();

            $table->index(['schedule_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('schedule_changes');
    }
};
