<?php

namespace App\Modules\CallTranscript\Services;

use App\Modules\CallTranscript\Exceptions\DriveDeleteRefused;
use App\Modules\CallTranscript\Models\Call;
use App\Modules\CallTranscript\Repositories\CallRepository;
use App\Modules\CallTranscript\Services\Gemini\GeminiTranscriber;
use App\Modules\CallTranscript\Services\Google\Drive;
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
        private readonly CallRepository $calls,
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
     * Daily job. Audio goes after audio_retention_days, the whole call after transcript_retention_days,
     * both counted from the call time. One call that cannot be cleaned (rescue() reports it) does not
     * stop the others.
     */
    public function purgeExpired(): void
    {
        $this->calls->calledBefore(now()->subDays((int) config('calls.transcript_retention_days')))
            ->each(fn (Call $call) => rescue(function () use ($call): void {
                // The transcript is ours to delete even when Drive refuses its file.
                $this->tryDeleteFromDrive($call);
                $this->deleteCopies($call);
                $call->delete();
            }));

        $this->calls->finishedWithAudioBefore(now()->subDays((int) config('calls.audio_retention_days')))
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

    /**
     * The local copy goes first. Gemini drops uploaded files by itself after 48 hours, so a Gemini
     * error (a changed key, a file that already expired) is only logged and never keeps the audio
     * here or blocks a permanent delete whose Drive file is already gone.
     */
    private function deleteCopies(Call $call): void
    {
        if ($call->audio_path !== null) {
            Storage::disk('local')->delete($call->audio_path);
        }

        if ($call->gemini_file_name !== null) {
            try {
                $this->gemini->delete($call->gemini_file_name);
            } catch (Throwable $exception) {
                Log::warning('File audio belum terhapus dari Gemini; Gemini menghapusnya sendiri setelah 48 jam.', [
                    'call_id' => $call->id,
                    'reason' => $exception::class,
                ]);
            }
        }
    }
}
