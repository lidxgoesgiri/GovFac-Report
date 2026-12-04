<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('calls', function (Blueprint $table) {
            $table->id();
            $table->string('drive_file_id')->unique();
            $table->string('file_name');
            $table->string('md5_checksum', 32)->nullable();
            $table->unsignedBigInteger('size_bytes')->default(0);
            $table->string('phone_number', 32)->nullable();
            $table->string('contact_name')->nullable();
            $table->timestamp('called_at')->nullable()->index();
            // When the poller last read size and checksum, and when two reads in a row agreed.
            $table->timestamp('observed_at')->nullable();
            $table->timestamp('stable_at')->nullable();
            $table->string('status', 20)->default('pending')->index();
            $table->text('error_message')->nullable();
            $table->string('audio_path')->nullable();
            $table->timestamp('audio_deleted_at')->nullable();
            $table->timestamp('drive_deleted_at')->nullable();
            $table->string('gemini_file_name')->nullable();
            $table->unsignedInteger('duration_seconds')->nullable();
            $table->text('summary')->nullable();
            $table->json('tags')->nullable();
            $table->char('me_speaker', 1)->nullable();
            $table->float('me_confidence')->nullable();
            $table->boolean('one_sided')->default(false);
            $table->boolean('speakers_swapped')->default(false);
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('calls');
    }
};
