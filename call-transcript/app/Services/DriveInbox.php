<?php

namespace App\Services;

use App\Enums\CallStatus;
use App\Jobs\ProcessCall;
use App\Models\Call;
use App\Services\Google\Drive;
use App\Support\AudioFormat;
use App\Support\RecordingFileName;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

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

    public function __construct(private readonly Drive $drive) {}

    public function poll(): void
    {
        $folderId = (string) config('services.drive.inbox_folder_id');
        $pollStartedAt = now();
        $pageToken = $this->savedPageToken();

        if ($pageToken === null) {
            // First run: take the cursor before listing, so nothing uploaded in between is missed.
            $pageToken = $this->drive->startPageToken();

            foreach ($this->drive->filesInFolder($folderId) as $file) {
                $this->observe($file, $folderId);
            }

            $this->savePageToken($pageToken);
        }

        do {
            $page = $this->drive->changes($pageToken);

            foreach ($page['changes'] ?? [] as $change) {
                if (! ($change['removed'] ?? false) && isset($change['file'])) {
                    $this->observe($change['file'], $folderId);
                }
            }

            $pageToken = $page['nextPageToken'] ?? $page['newStartPageToken'];
            $this->savePageToken($pageToken);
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

        $call = Call::query()->firstOrNew(['drive_file_id' => $file['id']]);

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
        Call::query()
            ->where('status', CallStatus::Pending)
            ->whereNull('stable_at')
            ->where('observed_at', '<', $pollStartedAt)
            // By id, not by offset: rows leave the filter as they are confirmed.
            ->lazyById()
            ->each(function (Call $call): void {
                $file = $this->drive->file($call->drive_file_id);

                if ($file === null || ($file['trashed'] ?? false)) {
                    $call->delete();

                    return;
                }

                $md5 = $file['md5Checksum'] ?? null;
                $size = (int) ($file['size'] ?? 0);

                if ($md5 !== null && $md5 === $call->md5_checksum && $size === $call->size_bytes) {
                    $call->update(['stable_at' => now()]);
                    ProcessCall::dispatch($call->id);

                    return;
                }

                $call->update(['md5_checksum' => $md5, 'size_bytes' => $size, 'observed_at' => now()]);
            });
    }

    private function savedPageToken(): ?string
    {
        return DB::table('sync_states')->where('key', self::PAGE_TOKEN)->value('value');
    }

    private function savePageToken(string $pageToken): void
    {
        DB::table('sync_states')->updateOrInsert(
            ['key' => self::PAGE_TOKEN],
            ['value' => $pageToken, 'created_at' => now(), 'updated_at' => now()],
        );
    }
}
