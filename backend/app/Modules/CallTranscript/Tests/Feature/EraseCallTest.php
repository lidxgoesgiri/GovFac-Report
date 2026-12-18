<?php

namespace App\Modules\CallTranscript\Tests\Feature;

use App\Modules\CallTranscript\Enums\CallStatus;
use App\Modules\CallTranscript\Models\Call;
use App\Modules\CallTranscript\Services\CallEraser;
use App\Modules\CallTranscript\Tests\CallTranscriptTestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

class EraseCallTest extends CallTranscriptTestCase
{
    use RefreshDatabase;

    /** @var int status Drive answers to a delete */
    private int $driveDeleteStatus = 204;

    /** @var int status Gemini answers to a delete */
    private int $geminiDeleteStatus = 200;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.gemini.key' => 'gemini-key']);
        $this->fakeServiceAccountToken();
        Storage::fake('local');

        Http::fake(function (Request $request) {
            return match (true) {
                str_starts_with($request->url(), 'https://www.googleapis.com/drive/v3/files/') => Http::response(null, $this->driveDeleteStatus),
                str_starts_with($request->url(), 'https://generativelanguage.googleapis.com/v1beta/files/') => Http::response([], $this->geminiDeleteStatus),
                default => Http::response('unexpected', 500),
            };
        });
    }

    public function test_permanent_delete_removes_drive_gemini_local_audio_and_rows(): void
    {
        $this->signInAsAdmin();
        $call = $this->callWithAudio(['gemini_file_name' => 'files/abc']);

        $this->deleteJson("/api/v1/admin/calls/{$call->id}")->assertNoContent();

        $this->assertModelMissing($call);
        $this->assertDatabaseCount('call_segments', 0);
        $this->assertDatabaseCount('call_action_items', 0);
        Storage::disk('local')->assertMissing('calls/1.m4a');
        Http::assertSent(fn (Request $r) => $r->method() === 'DELETE' && str_contains($r->url(), "/drive/v3/files/{$call->drive_file_id}"));
        Http::assertSent(fn (Request $r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/v1beta/files/abc'));
    }

    public function test_nothing_is_deleted_when_drive_refuses(): void
    {
        $this->signInAsAdmin();
        $this->driveDeleteStatus = 403;
        $call = $this->callWithAudio();

        $this->deleteJson("/api/v1/admin/calls/{$call->id}")
            ->assertConflict()
            ->assertJsonPath('code', 'drive_delete_refused');

        $this->assertModelExists($call);
        Storage::disk('local')->assertExists('calls/1.m4a');
    }

    public function test_a_file_already_gone_from_drive_does_not_block_the_delete(): void
    {
        $this->signInAsAdmin();
        $this->driveDeleteStatus = 404;
        $call = $this->callWithAudio();

        $this->deleteJson("/api/v1/admin/calls/{$call->id}")->assertNoContent();

        $this->assertModelMissing($call);
    }

    public function test_a_gemini_error_does_not_block_a_permanent_delete_or_the_retention(): void
    {
        $this->signInAsAdmin();
        config(['calls.audio_retention_days' => 90, 'calls.transcript_retention_days' => 120]);
        $this->geminiDeleteStatus = 403;
        $deleted = $this->callWithAudio(['gemini_file_name' => 'files/abc'], 'calls/1.m4a');
        $expiredAudio = $this->callWithAudio(['called_at' => now()->subDays(91), 'gemini_file_name' => 'files/def'], 'calls/2.m4a');

        $this->deleteJson("/api/v1/admin/calls/{$deleted->id}")->assertNoContent();
        app(CallEraser::class)->purgeExpired();

        $this->assertModelMissing($deleted);
        Storage::disk('local')->assertMissing('calls/1.m4a');
        $this->assertNotNull($expiredAudio->refresh()->audio_deleted_at);
        Storage::disk('local')->assertMissing('calls/2.m4a');
        Http::assertSent(fn (Request $r) => $r->method() === 'DELETE' && str_ends_with($r->url(), '/v1beta/files/def'));
    }

    public function test_a_call_being_processed_cannot_be_deleted(): void
    {
        $this->signInAsAdmin();
        $call = $this->callWithAudio(['status' => CallStatus::Processing]);

        $this->deleteJson("/api/v1/admin/calls/{$call->id}")
            ->assertConflict()
            ->assertJsonPath('current_status', 'processing');

        $this->assertModelExists($call);
        Http::assertNothingSent();
    }

    public function test_default_audio_retention_is_90_days(): void
    {
        $this->assertSame(90, config('calls.audio_retention_days'));
    }

    public function test_retention_counts_from_the_call_time_and_deletes_old_audio_then_whole_calls(): void
    {
        config(['calls.audio_retention_days' => 90, 'calls.transcript_retention_days' => 120]);
        // Rows created just now: only the call time from the file name makes the first three old.
        $recent = $this->callWithAudio(['called_at' => now()->subDays(89)], 'calls/1.m4a');
        $oldAudio = $this->callWithAudio(['called_at' => now()->subDays(91)], 'calls/2.m4a');
        $expired = $this->callWithAudio(['called_at' => now()->subDays(121)], 'calls/3.m4a');
        $undated = $this->callWithAudio(['called_at' => null, 'created_at' => now()->subDays(91)], 'calls/4.m4a');

        app(CallEraser::class)->purgeExpired();

        $this->assertNull($recent->refresh()->audio_deleted_at);
        Storage::disk('local')->assertExists('calls/1.m4a');

        $oldAudio->refresh();
        $this->assertNotNull($oldAudio->audio_deleted_at);
        $this->assertNotNull($oldAudio->drive_deleted_at);
        $this->assertNull($oldAudio->audio_path);
        $this->assertNotNull($oldAudio->summary, 'the transcript outlives the audio');
        Storage::disk('local')->assertMissing('calls/2.m4a');

        $this->assertModelMissing($expired);
        Storage::disk('local')->assertMissing('calls/3.m4a');

        $this->assertNotNull($undated->refresh()->audio_deleted_at, 'without a call time the age counts from when the file was found');
        Storage::disk('local')->assertMissing('calls/4.m4a');
    }

    public function test_retention_still_clears_local_audio_when_drive_refuses_and_retries_drive_later(): void
    {
        config(['calls.audio_retention_days' => 90, 'calls.transcript_retention_days' => 120]);
        $this->driveDeleteStatus = 403;
        $call = $this->callWithAudio(['called_at' => now()->subDays(91)]);

        app(CallEraser::class)->purgeExpired();

        $call->refresh();
        $this->assertNotNull($call->audio_deleted_at);
        $this->assertNull($call->drive_deleted_at, 'the next daily run tries Drive again');
        Storage::disk('local')->assertMissing('calls/1.m4a');
    }

    public function test_the_purge_command_runs_the_retention(): void
    {
        $expired = $this->callWithAudio(['called_at' => now()->subDays(91)]);

        $this->artisan('calls:purge-expired')->assertSuccessful();

        $this->assertModelMissing($expired);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function callWithAudio(array $attributes = [], string $path = 'calls/1.m4a'): Call
    {
        Storage::disk('local')->put($path, 'AUDIO');

        $call = Call::factory()->done()->create(['audio_path' => $path, ...$attributes]);
        $call->segments()->create(['position' => 0, 'speaker' => 'petugas', 'start_ms' => 0, 'end_ms' => 1000, 'text' => 'Halo']);
        $call->actionItems()->create(['position' => 0, 'description' => 'Telepon balik']);

        return $call;
    }
}
