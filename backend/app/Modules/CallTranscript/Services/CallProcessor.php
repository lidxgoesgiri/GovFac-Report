<?php

namespace App\Modules\CallTranscript\Services;

use App\Modules\CallTranscript\Enums\CallStatus;
use App\Modules\CallTranscript\Events\CallProcessed;
use App\Modules\CallTranscript\Models\Call;
use App\Modules\CallTranscript\Repositories\CallRepository;
use App\Modules\CallTranscript\Services\Gemini\GeminiTranscriber;
use App\Modules\CallTranscript\Services\Google\Drive;
use App\Modules\CallTranscript\Support\AudioFormat;
use App\Modules\Report\Contracts\TagCatalog;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Downloads one recording, has Gemini transcribe it, stores the result, and notifies admins.
 */
class CallProcessor
{
    public function __construct(
        private readonly CallRepository $calls,
        private readonly Drive $drive,
        private readonly GeminiTranscriber $gemini,
        private readonly TagCatalog $tags,
    ) {}

    /**
     * Only the attempt that moves the call out of pending may work on it; retries of that same
     * job may also pick it up from processing. Any other caller returns without doing anything.
     */
    public function process(int $callId, bool $isRetry): void
    {
        $claimable = $isRetry ? [CallStatus::Pending, CallStatus::Processing] : [CallStatus::Pending];

        if (! $this->calls->claim($callId, $claimable)) {
            return;
        }

        $call = $this->calls->findOrFail($callId);
        $mimeType = AudioFormat::mimeType($call->file_name)
            ?? throw new RuntimeException('Format '.AudioFormat::extension($call->file_name).' tidak bisa dibaca Gemini. Atur Cube ACR ke M4A.');

        $audioPath = $this->localAudio($call);

        // A retry uploads again; the file of the failed attempt is removed first.
        if ($call->gemini_file_name !== null) {
            $this->gemini->delete($call->gemini_file_name);
        }

        $uploaded = $this->gemini->upload(Storage::disk('local')->path($audioPath), $mimeType, $call->file_name);
        $call->update(['gemini_file_name' => $uploaded['name']]);

        $transcript = $this->gemini->transcribe($uploaded['uri'], $mimeType, $this->tags->allNames());
        $this->calls->storeTranscript($call, $transcript);

        // The transcript is stored, so Gemini no longer needs the audio. If this fails the name stays
        // recorded and the retention job or a permanent delete removes the file later.
        rescue(function () use ($uploaded, $call): void {
            $this->gemini->delete($uploaded['name']);
            $call->update(['gemini_file_name' => null]);
        });

        CallProcessed::dispatch($call->refresh());
    }

    public function markFailed(int $callId, ?string $reason): void
    {
        $this->calls->markFailed($callId, Str::limit($reason ?? 'Pemrosesan gagal.', 1000));
    }

    /**
     * Downloads the recording once; retries reuse the local copy.
     */
    private function localAudio(Call $call): string
    {
        $disk = Storage::disk('local');

        if ($call->audio_path !== null && $disk->exists($call->audio_path)) {
            return $call->audio_path;
        }

        $path = 'calls/'.$call->id.'.'.AudioFormat::extension($call->file_name);
        $partial = $path.'.part';
        $disk->makeDirectory('calls');

        try {
            $this->drive->download($call->drive_file_id, $disk->path($partial));
            $disk->move($partial, $path);
        } finally {
            $disk->delete($partial);
        }

        $call->update(['audio_path' => $path]);

        return $path;
    }
}
