<?php

namespace App\Jobs;

use App\Enums\CallStatus;
use App\Models\Call;
use App\Services\Gemini\GeminiTranscriber;
use App\Services\Gemini\Transcript;
use App\Services\Google\Drive;
use App\Services\TelegramNotifier;
use App\Support\AudioFormat;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Downloads one recording, has Gemini transcribe it and stores the result.
 *
 * The database queue hands each job to one worker (FOR UPDATE SKIP LOCKED on PostgreSQL), and the
 * status claim below stops a second job for the same call from processing it again.
 */
class ProcessCall implements ShouldQueue
{
    use Queueable;

    /**
     * The first attempt plus three retries.
     */
    public int $tries = 4;

    public int $timeout = 600;

    public function __construct(public readonly int $callId) {}

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [60, 300, 900];
    }

    public function handle(Drive $drive, GeminiTranscriber $gemini, TelegramNotifier $telegram): void
    {
        // Only the job that moves the call out of pending may work on it; its own retries continue.
        $claimable = $this->attempts() > 1 ? [CallStatus::Pending, CallStatus::Processing] : [CallStatus::Pending];
        $claimed = Call::query()->whereKey($this->callId)->whereIn('status', $claimable)
            ->update(['status' => CallStatus::Processing, 'error_message' => null]);

        if ($claimed === 0) {
            return;
        }

        $call = Call::query()->findOrFail($this->callId);
        $mimeType = AudioFormat::mimeType($call->file_name)
            ?? throw new RuntimeException('Format '.AudioFormat::extension($call->file_name).' tidak bisa dibaca Gemini. Atur Cube ACR ke M4A.');

        $audioPath = $this->localAudio($call, $drive);

        // A retry uploads again; the file of the failed attempt is removed first.
        if ($call->gemini_file_name !== null) {
            $gemini->delete($call->gemini_file_name);
        }

        $uploaded = $gemini->upload(Storage::disk('local')->path($audioPath), $mimeType, $call->file_name);
        $call->update(['gemini_file_name' => $uploaded['name']]);

        $this->store($call, $gemini->transcribe($uploaded['uri'], $mimeType));

        // The transcript is stored, so Gemini no longer needs the audio. If this fails the name stays
        // recorded and the retention job or a permanent delete removes the file later.
        rescue(function () use ($gemini, $uploaded, $call): void {
            $gemini->delete($uploaded['name']);
            $call->update(['gemini_file_name' => null]);
        });

        $telegram->callReady($call);
    }

    public function failed(?Throwable $exception): void
    {
        Call::query()->whereKey($this->callId)->update([
            'status' => CallStatus::Failed,
            'error_message' => Str::limit($exception?->getMessage() ?? 'Pemrosesan gagal.', 1000),
        ]);
    }

    /**
     * Downloads the recording once; retries reuse the local copy.
     */
    private function localAudio(Call $call, Drive $drive): string
    {
        $disk = Storage::disk('local');

        if ($call->audio_path !== null && $disk->exists($call->audio_path)) {
            return $call->audio_path;
        }

        $path = 'calls/'.$call->id.'.'.AudioFormat::extension($call->file_name);
        $partial = $path.'.part';
        $disk->makeDirectory('calls');

        try {
            $drive->download($call->drive_file_id, $disk->path($partial));
            $disk->move($partial, $path);
        } finally {
            $disk->delete($partial);
        }

        $call->update(['audio_path' => $path]);

        return $path;
    }

    private function store(Call $call, Transcript $transcript): void
    {
        DB::transaction(function () use ($call, $transcript): void {
            $call->segments()->delete();
            $call->actionItems()->delete();

            $call->segments()->createMany(array_map(
                fn (array $segment, int $position): array => [...$segment, 'position' => $position],
                $transcript->segments,
                array_keys($transcript->segments),
            ));

            $call->actionItems()->createMany(array_map(
                fn (string $description, int $position): array => ['description' => $description, 'position' => $position],
                $transcript->actionItems,
                array_keys($transcript->actionItems),
            ));

            $call->update([
                'status' => CallStatus::Done,
                'summary' => $transcript->summary,
                'tags' => $transcript->tags,
                'me_speaker' => $transcript->meSpeaker,
                'me_confidence' => $transcript->meConfidence,
                'one_sided' => $transcript->oneSided,
                'duration_seconds' => $transcript->durationSeconds(),
                'processed_at' => now(),
            ]);
        });
    }
}
