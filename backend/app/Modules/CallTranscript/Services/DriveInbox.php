<?php

namespace App\Modules\CallTranscript\Services;

use App\Modules\CallTranscript\Enums\CallStatus;
use App\Modules\CallTranscript\Jobs\ProcessCall;
use App\Modules\CallTranscript\Models\Call;
use App\Modules\CallTranscript\Repositories\CallRepository;
use App\Modules\CallTranscript\Repositories\SyncStateRepository;
use App\Modules\CallTranscript\Services\Google\Drive;
use App\Modules\CallTranscript\Support\AudioFormat;
use App\Modules\CallTranscript\Support\RecordingFileName;
use Carbon\CarbonInterface;

/**
 * Finds new recordings in the Drive folder Call_Recordings_Inbox through the changes feed.
 *
 * A recording is only processed once Drive reports an md5 checksum and the same size and checksum
 * in two polls in a row, so a file that is still uploading is never sent to Gemini half-finished.
 * The unique drive_file_id keeps one row per file however often Drive reports it.
 */
class DriveInbox
{
    private const PAGE_TOKEN = 'drive.page_token';

    public function __construct(
        private readonly Drive $drive,
        private readonly CallRepository $calls,
        private readonly SyncStateRepository $state,
    ) {}

    public function isConfigured(): bool
    {
        return filled(config('services.drive.credentials')) && filled(config('services.drive.inbox_folder_id'));
    }

    public function poll(): void
    {
        $folderId = (string) config('services.drive.inbox_folder_id');
        $pollStartedAt = now();
        $pageToken = $this->state->get(self::PAGE_TOKEN);

        if ($pageToken === null) {
            // First run: take the cursor before listing, so nothing uploaded in between is missed.
            $pageToken = $this->drive->startPageToken();

            foreach ($this->drive->filesInFolder($folderId) as $file) {
                $this->observe($file, $folderId);
            }

            $this->state->put(self::PAGE_TOKEN, $pageToken);
        }

        do {
            $page = $this->drive->changes($pageToken);

            foreach ($page['changes'] ?? [] as $change) {
                if (! ($change['removed'] ?? false) && isset($change['file'])) {
                    $this->observe($change['file'], $folderId);
                }
            }

            $pageToken = $page['nextPageToken'] ?? $page['newStartPageToken'];
            $this->state->put(self::PAGE_TOKEN, $pageToken);
        } while (isset($page['nextPageToken']));

        $this->confirmFinishedUploads($pollStartedAt);
    }

    /**
     * @param  array<string, mixed>  $file
     */
    private function observe(array $file, string $folderId): void
    {
        if (($file['trashed'] ?? false)
            || ! in_array($folderId, $file['parents'] ?? [], true)
            || ! AudioFormat::isRecording((string) $file['name'])) {
            return;
        }

        $call = $this->calls->forDriveFile($file['id']);

        // Once a file was confirmed it belongs to the processing job, whatever Drive reports later.
        if ($call->exists && ($call->status !== CallStatus::Pending || $call->stable_at !== null)) {
            return;
        }

        $call->fill([
            'file_name' => $file['name'],
            'md5_checksum' => $file['md5Checksum'] ?? null,
            'size_bytes' => (int) ($file['size'] ?? 0),
            'observed_at' => now(),
            ...RecordingFileName::parse((string) $file['name']),
        ])->save();
    }

    /**
     * Second read of every file first seen in an earlier poll: an unchanged size and checksum means
     * the upload is finished.
     */
    private function confirmFinishedUploads(CarbonInterface $pollStartedAt): void
    {
        $this->calls->awaitingSecondLook($pollStartedAt)->each(function (Call $call): void {
            $file = $this->drive->file($call->drive_file_id);

            if ($file === null || ($file['trashed'] ?? false)) {
                $call->delete();

                return;
            }

            $md5 = $file['md5Checksum'] ?? null;
            $size = (int) ($file['size'] ?? 0);

            if ($md5 !== null && $md5 === $call->md5_checksum && $size === $call->size_bytes) {
                // Queued before it is marked stable, so a failed push is retried by the next poll.
                // Should the push succeed and the update fail, the extra job finds nothing to claim.
                ProcessCall::dispatch($call->id);
                $call->update(['stable_at' => now()]);

                return;
            }

            $call->update(['md5_checksum' => $md5, 'size_bytes' => $size, 'observed_at' => now()]);
        });
    }
}
