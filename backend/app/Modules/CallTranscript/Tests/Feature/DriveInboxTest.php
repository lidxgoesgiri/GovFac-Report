<?php

namespace App\Modules\CallTranscript\Tests\Feature;

use App\Modules\CallTranscript\Enums\CallStatus;
use App\Modules\CallTranscript\Jobs\ProcessCall;
use App\Modules\CallTranscript\Models\Call;
use App\Modules\CallTranscript\Services\DriveInbox;
use App\Modules\CallTranscript\Tests\CallTranscriptTestCase as TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use RuntimeException;

class DriveInboxTest extends TestCase
{
    use RefreshDatabase;

    private const FOLDER = 'inbox-folder';

    /** @var list<array<string, mixed>> what files.list returns on the first run */
    private array $folderFiles = [];

    /** @var list<array<string, mixed>> changes.list pages, served in order */
    private array $changePages = [];

    /** @var array<string, list<array<string, mixed>>> files.get answers per file, served in order (the last one repeats) */
    private array $fileReads = [];

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.drive.inbox_folder_id' => self::FOLDER]);
        $this->fakeServiceAccountToken();
        Queue::fake();

        Http::fake(function (Request $request) {
            $path = (string) parse_url($request->url(), PHP_URL_PATH);

            return match (true) {
                str_ends_with($path, '/changes/startPageToken') => Http::response(['startPageToken' => 'token-1']),
                str_ends_with($path, '/changes') => Http::response(array_shift($this->changePages) ?? ['newStartPageToken' => 'token-9', 'changes' => []]),
                str_ends_with($path, '/files') => Http::response(['files' => $this->folderFiles]),
                default => $this->fileRead(basename($path)),
            };
        });
    }

    public function test_the_first_poll_saves_the_cursor_and_picks_up_recordings_already_in_the_folder(): void
    {
        $this->folderFiles = [
            $this->file('rec-1', '2026-11-29_19-30_+6281234567890.m4a', 1000, 'md5-a'),
            $this->file('note', 'catatan.txt', 10, 'md5-b'),
            $this->file('elsewhere', '2026-11-29_20-00_+628111.m4a', 1000, 'md5-c', parents: ['other-folder']),
        ];

        app(DriveInbox::class)->poll();

        $call = Call::query()->sole();
        $this->assertSame('rec-1', $call->drive_file_id);
        $this->assertSame('+6281234567890', $call->phone_number);
        $this->assertSame('2026-11-29 12:30:00', $call->called_at->toDateTimeString());
        $this->assertSame(CallStatus::Pending, $call->status);
        $this->assertNull($call->stable_at);
        $this->assertSame('token-9', DB::table('call_sync_states')->value('value'));
        Queue::assertNothingPushed();
    }

    public function test_a_recording_is_processed_only_once_two_polls_agree_on_size_and_checksum(): void
    {
        $this->changePages = [['newStartPageToken' => 'token-2', 'changes' => [['fileId' => 'rec-1', 'file' => $this->file('rec-1', 'a.m4a', 100, 'md5-a')]]]];
        $this->fileReads['rec-1'] = [
            $this->file('rec-1', 'a.m4a', 200, 'md5-b'),
            $this->file('rec-1', 'a.m4a', 200, 'md5-b'),
        ];
        DB::table('call_sync_states')->insert(['key' => 'drive.page_token', 'value' => 'token-1']);

        app(DriveInbox::class)->poll();
        $this->assertSame(100, Call::query()->sole()->size_bytes);

        // Still uploading: the second read differs from the first.
        $this->travel(2)->minutes();
        app(DriveInbox::class)->poll();
        Queue::assertNothingPushed();
        $this->assertSame(200, Call::query()->sole()->size_bytes);

        // Unchanged since the last poll: the upload is finished.
        $this->travel(2)->minutes();
        app(DriveInbox::class)->poll();

        $call = Call::query()->sole();
        $this->assertNotNull($call->stable_at);
        Queue::assertPushed(ProcessCall::class, fn (ProcessCall $job) => $job->callId === $call->id);
        Queue::assertPushed(ProcessCall::class, 1);

        // Once confirmed the call is never dispatched again.
        $this->travel(2)->minutes();
        app(DriveInbox::class)->poll();
        Queue::assertPushed(ProcessCall::class, 1);
    }

    public function test_a_recording_that_could_not_be_queued_is_queued_by_the_next_poll(): void
    {
        $this->changePages = [['newStartPageToken' => 'token-2', 'changes' => [['fileId' => 'rec-1', 'file' => $this->file('rec-1', 'a.m4a', 100, 'md5-a')]]]];
        $this->fileReads['rec-1'] = [$this->file('rec-1', 'a.m4a', 100, 'md5-a')];
        DB::table('call_sync_states')->insert(['key' => 'drive.page_token', 'value' => 'token-1']);
        app(DriveInbox::class)->poll();

        // The upload is confirmed while the queue is unreachable.
        Queue::fake()->beforePushing(fn () => throw new RuntimeException('Redis tidak bisa dihubungi.'));
        $this->travel(2)->minutes();
        $this->assertThrows(fn () => app(DriveInbox::class)->poll(), RuntimeException::class, 'Redis tidak bisa dihubungi.');
        $this->assertNull(Call::query()->sole()->stable_at);

        Queue::fake();
        $this->travel(2)->minutes();
        app(DriveInbox::class)->poll();

        $this->assertNotNull(Call::query()->sole()->stable_at);
        Queue::assertPushed(ProcessCall::class, 1);
    }

    public function test_a_file_without_a_checksum_is_never_processed(): void
    {
        $this->changePages = [['newStartPageToken' => 'token-2', 'changes' => [['fileId' => 'rec-1', 'file' => $this->file('rec-1', 'a.m4a', 100, null)]]]];
        $this->fileReads['rec-1'] = [$this->file('rec-1', 'a.m4a', 100, null)];
        DB::table('call_sync_states')->insert(['key' => 'drive.page_token', 'value' => 'token-1']);

        app(DriveInbox::class)->poll();
        $this->travel(2)->minutes();
        app(DriveInbox::class)->poll();
        $this->travel(2)->minutes();
        app(DriveInbox::class)->poll();

        Queue::assertNothingPushed();
    }

    public function test_the_same_file_reported_twice_creates_one_row(): void
    {
        $recording = $this->file('rec-1', 'a.m4a', 100, 'md5-a');
        $this->folderFiles = [$recording];
        $this->changePages = [['newStartPageToken' => 'token-2', 'changes' => [
            ['fileId' => 'rec-1', 'file' => $recording],
            ['fileId' => 'rec-1', 'file' => $recording],
        ]]];

        app(DriveInbox::class)->poll();

        $this->assertDatabaseCount('calls', 1);
    }

    public function test_later_polls_continue_from_the_saved_page_token(): void
    {
        DB::table('call_sync_states')->insert(['key' => 'drive.page_token', 'value' => 'token-7']);

        app(DriveInbox::class)->poll();

        Http::assertSent(fn (Request $request) => str_contains($request->url(), '/changes?') && str_contains($request->url(), 'pageToken=token-7'));
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'startPageToken'));
        $this->assertSame('token-9', DB::table('call_sync_states')->value('value'));
    }

    public function test_removed_and_trashed_files_are_ignored(): void
    {
        DB::table('call_sync_states')->insert(['key' => 'drive.page_token', 'value' => 'token-1']);
        $this->changePages = [['newStartPageToken' => 'token-2', 'changes' => [
            ['fileId' => 'gone', 'removed' => true],
            ['fileId' => 'trash', 'file' => [...$this->file('trash', 'b.m4a', 100, 'md5'), 'trashed' => true]],
        ]]];

        app(DriveInbox::class)->poll();

        $this->assertDatabaseCount('calls', 0);
    }

    /**
     * @param  list<string>  $parents
     * @return array<string, mixed>
     */
    private function file(string $id, string $name, int $size, ?string $md5, array $parents = [self::FOLDER]): array
    {
        return array_filter([
            'id' => $id,
            'name' => $name,
            'parents' => $parents,
            'size' => (string) $size,
            'md5Checksum' => $md5,
            'trashed' => false,
        ], fn ($value) => $value !== null);
    }

    private function fileRead(string $fileId): mixed
    {
        $reads = $this->fileReads[$fileId] ?? [];

        if ($reads === []) {
            return Http::response([], 404);
        }

        $read = count($reads) > 1 ? array_shift($this->fileReads[$fileId]) : $reads[0];

        return Http::response($read);
    }
}
