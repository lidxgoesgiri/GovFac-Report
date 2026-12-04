<?php

namespace App\Services;

use App\Enums\CallStatus;
use App\Models\Call;
use App\Services\Gemini\GeminiTranscriber;
use App\Services\Google\Drive;
use App\Services\Google\DriveDeleteRefused;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Deletes recordings and transcripts: on request (permanent delete) and after the retention period.
 */
class CallEraser
{
    public function __construct(
        private readonly Drive $drive,
        private readonly GeminiTranscriber $gemini,
    ) {}

    /**
     * Deletes the Drive file, the Gemini file, the local copy and the database rows.
     * Nothing is deleted when Drive refuses, so the owner can delete the file in Drive and retry.
     *
     * @throws DriveDeleteRefused
     */
    public function erase(Call $call): void
    {
        $this->deleteFromDrive($call);
        $this->deleteCopies($call);
        $call->delete();
    }

    /**
     * Daily job. Audio goes after audio_retention_days, the whole call after transcript_retention_days.
     */
    public function purgeExpired(): void
    {
        // One call that cannot be cleaned (rescue() reports it) must not stop the others. Iterating by id
        // keeps every row in view while rows are deleted or leave the filter.
        Call::query()
            ->where('created_at', '<', now()->subDays(config('calls.transcript_retention_days')))
            ->lazyById()
            ->each(fn (Call $call) => rescue(function () use ($call): void {
                // The transcript is ours to delete even when Drive refuses its file.
                $this->tryDeleteFromDrive($call);
                $this->deleteCopies($call);
                $call->delete();
            }));

        Call::query()
            ->where('created_at', '<', now()->subDays(config('calls.audio_retention_days')))
            ->whereIn('status', [CallStatus::Done, CallStatus::Failed])
            ->where(fn ($query) => $query->whereNull('audio_deleted_at')->orWhereNull('drive_deleted_at'))
            ->lazyById()
            ->each(fn (Call $call) => rescue(function () use ($call): void {
                $this->deleteCopies($call);
                $call->update(['audio_path' => null, 'gemini_file_name' => null, 'audio_deleted_at' => $call->audio_deleted_at ?? now()]);
                $this->tryDeleteFromDrive($call);
            }));
    }

    private function deleteFromDrive(Call $call): void
    {
        if ($call->drive_deleted_at === null) {
            $this->drive->delete($call->drive_file_id);
            $call->update(['drive_deleted_at' => now()]);
        }
    }

    /**
     * Drive refusing (or being unreachable) is logged and retried by the next daily run.
     */
    private function tryDeleteFromDrive(Call $call): void
    {
        try {
            $this->deleteFromDrive($call);
        } catch (Throwable $exception) {
            Log::warning('Rekaman lama belum terhapus dari Google Drive.', [
                'call_id' => $call->id,
                'reason' => $exception instanceof DriveDeleteRefused ? 'bukan pemilik file' : $exception::class,
            ]);
        }
    }

    private function deleteCopies(Call $call): void
    {
        if ($call->gemini_file_name !== null) {
            $this->gemini->delete($call->gemini_file_name);
        }

        if ($call->audio_path !== null) {
            Storage::disk('local')->delete($call->audio_path);
        }
    }
}
