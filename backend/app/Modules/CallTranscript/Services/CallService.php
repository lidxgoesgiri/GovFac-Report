<?php

namespace App\Modules\CallTranscript\Services;

use App\Modules\CallTranscript\Enums\CallCategory;
use App\Modules\CallTranscript\Enums\CallStatus;
use App\Modules\CallTranscript\Exceptions\AudioExpired;
use App\Modules\CallTranscript\Exceptions\CallStateConflict;
use App\Modules\CallTranscript\Exceptions\DriveDeleteRefused;
use App\Modules\CallTranscript\Jobs\ProcessCall;
use App\Modules\CallTranscript\Models\Call;
use App\Modules\CallTranscript\Repositories\CallRepository;
use App\Modules\CallTranscript\Support\AudioFormat;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Storage;

class CallService
{
    /**
     * A confirmed call left pending this long lost its job (the queue was down or emptied): a
     * running job moves it to processing at once.
     */
    private const STUCK_PENDING_HOURS = 2;

    public function __construct(
        private readonly CallRepository $calls,
        private readonly CallEraser $eraser,
    ) {}

    /**
     * @return LengthAwarePaginator<int, Call>
     */
    public function list(
        string $keyword,
        ?CallCategory $category,
        ?string $tag,
        ?CallStatus $status,
        int $perPage,
        ?CarbonInterface $from = null,
        ?CarbonInterface $to = null,
    ): LengthAwarePaginator {
        return $this->calls->paginate($keyword, $category, $tag, $status, $perPage, $from, $to);
    }

    /**
     * @throws ModelNotFoundException
     */
    public function detail(int $id): Call
    {
        return $this->calls->findWithTranscriptOrFail($id);
    }

    /**
     * Where the local copy of the recording is, for streaming to the owner.
     *
     * @return array{path: string, mime_type: string}
     *
     * @throws ModelNotFoundException when the call or its audio does not exist
     * @throws AudioExpired when the audio was deleted after the retention period
     */
    public function audio(int $id): array
    {
        $call = $this->calls->findOrFail($id);

        if ($call->audio_deleted_at !== null) {
            throw new AudioExpired;
        }

        if ($call->audio_path === null || ! Storage::disk('local')->exists($call->audio_path)) {
            throw (new ModelNotFoundException)->setModel(Call::class, [$id]);
        }

        return [
            'path' => Storage::disk('local')->path($call->audio_path),
            'mime_type' => AudioFormat::mimeType($call->file_name) ?? 'application/octet-stream',
        ];
    }

    /**
     * Puts a failed call, or a call stuck in pending, back in the queue. A second job for a call
     * whose first job does show up after all finds nothing to claim.
     *
     * @throws ModelNotFoundException
     * @throws CallStateConflict when the call neither failed nor is stuck
     */
    public function retry(int $id): Call
    {
        $call = $this->calls->findOrFail($id);

        if (! $this->calls->resetForRetry($id, now()->subHours(self::STUCK_PENDING_HOURS))) {
            throw new CallStateConflict($call->status, 'Hanya panggilan yang gagal, atau yang tertahan di antrean lebih dari '.self::STUCK_PENDING_HOURS.' jam, yang bisa diproses ulang.');
        }

        ProcessCall::dispatch($id);

        return $this->calls->findWithTranscriptOrFail($id);
    }

    /**
     * Swaps which speaker is shown as "Saya".
     *
     * @throws ModelNotFoundException
     */
    public function swapSpeakers(int $id): Call
    {
        $call = $this->calls->findOrFail($id);
        $call->update(['speakers_swapped' => ! $call->speakers_swapped]);

        return $this->calls->findWithTranscriptOrFail($id);
    }

    /**
     * Permanently deletes the call, its recording in Drive and Gemini, and its transcript.
     *
     * @throws ModelNotFoundException
     * @throws CallStateConflict while the call is being processed
     * @throws DriveDeleteRefused
     */
    public function destroy(int $id): void
    {
        $call = $this->calls->findOrFail($id);

        if ($call->status === CallStatus::Processing) {
            throw new CallStateConflict($call->status, 'Panggilan sedang diproses. Hapus setelah prosesnya selesai.');
        }

        $this->eraser->erase($call);
    }
}
