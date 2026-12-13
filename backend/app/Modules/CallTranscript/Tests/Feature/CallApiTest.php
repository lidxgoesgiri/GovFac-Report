<?php

namespace App\Modules\CallTranscript\Tests\Feature;

use App\Modules\Auth\Models\User;
use App\Modules\CallTranscript\Enums\CallStatus;
use App\Modules\CallTranscript\Jobs\ProcessCall;
use App\Modules\CallTranscript\Models\Call;
use App\Modules\CallTranscript\Tests\CallTranscriptTestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;

class CallApiTest extends CallTranscriptTestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{string, string}>
     */
    public static function ownerOnlyEndpoints(): array
    {
        return [
            'feed' => ['GET', '/api/v1/calls'],
            'detail' => ['GET', '/api/v1/calls/1'],
            'audio' => ['GET', '/api/v1/calls/1/audio'],
            'retry' => ['POST', '/api/v1/calls/1/retry'],
            'swap speakers' => ['PATCH', '/api/v1/calls/1/speakers'],
            'delete' => ['DELETE', '/api/v1/calls/1'],
            'open action items' => ['GET', '/api/v1/calls/action-items'],
            'check action item' => ['PATCH', '/api/v1/calls/action-items/1'],
        ];
    }

    #[DataProvider('ownerOnlyEndpoints')]
    public function test_guests_get_401(string $method, string $uri): void
    {
        Call::factory()->create();

        $this->json($method, $uri)->assertUnauthorized();
    }

    #[DataProvider('ownerOnlyEndpoints')]
    public function test_any_other_account_gets_403_whatever_its_role(string $method, string $uri): void
    {
        config(['calls.owner_user_id' => User::factory()->create()->id]);
        Call::factory()->create();

        $this->actingAs(User::factory()->admin()->create(['email' => 'admin@example.com']), 'api')
            ->json($method, $uri)
            ->assertForbidden();
    }

    public function test_nobody_gets_in_while_owner_user_id_is_not_set(): void
    {
        $user = User::factory()->create();

        config(['calls.owner_user_id' => null]);
        $this->actingAs($user, 'api')->getJson('/api/v1/calls')->assertForbidden();

        config(['calls.owner_user_id' => '']);
        $this->actingAs($user, 'api')->getJson('/api/v1/calls')->assertForbidden();
    }

    public function test_the_access_check_tells_the_frontend_whether_to_show_the_menu(): void
    {
        $this->getJson('/api/v1/calls/access')->assertUnauthorized();

        $owner = User::factory()->create();
        config(['calls.owner_user_id' => (string) $owner->id]);

        $this->actingAs($owner, 'api')
            ->getJson('/api/v1/calls/access')
            ->assertOk()
            ->assertExactJson(['data' => ['owner' => true]]);

        $this->actingAs(User::factory()->create(), 'api')
            ->getJson('/api/v1/calls/access')
            ->assertOk()
            ->assertExactJson(['data' => ['owner' => false]]);
    }

    public function test_registering_with_the_owner_email_does_not_make_an_account_the_owner(): void
    {
        $owner = User::factory()->create(['email' => 'pemilik@example.com']);
        config(['calls.owner_user_id' => (string) $owner->id]);

        // Anyone can register the address the old OWNER_EMAIL setting named; it must grant nothing.
        $intruderId = $this->postJson('/api/v1/auth/register', [
            'name' => 'Penyusup',
            'email' => 'owner@example.com',
            'password' => 'rahasia-123',
            'password_confirmation' => 'rahasia-123',
        ])->assertCreated()->json('data.id');

        $this->actingAs(User::query()->findOrFail($intruderId), 'api')
            ->getJson('/api/v1/calls/access')
            ->assertExactJson(['data' => ['owner' => false]]);
        $this->getJson('/api/v1/calls')->assertForbidden();

        $this->actingAs($owner, 'api')
            ->getJson('/api/v1/calls/access')
            ->assertExactJson(['data' => ['owner' => true]]);
        $this->getJson('/api/v1/calls')->assertOk();
    }

    public function test_the_feed_lists_the_newest_call_first_with_its_summary(): void
    {
        $this->signInAsOwner();
        $older = Call::factory()->done()->create(['called_at' => now()->subDay()]);
        $newer = Call::factory()->done()->create(['called_at' => now(), 'contact_name' => 'Budi']);

        $this->getJson('/api/v1/calls')
            ->assertOk()
            ->assertJsonPath('data.0.id', $newer->id)
            ->assertJsonPath('data.0.label', 'Budi')
            ->assertJsonPath('data.0.excerpt', $newer->summary)
            ->assertJsonPath('data.0.match', null)
            ->assertJsonPath('data.1.id', $older->id)
            ->assertJsonPath('meta.total', 2);
    }

    public function test_the_feed_is_paginated(): void
    {
        $this->signInAsOwner();
        Call::factory()->count(3)->create();

        $this->getJson('/api/v1/calls?per_page=2')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.last_page', 2);
    }

    public function test_the_feed_filters_by_tag_and_status_and_rejects_unknown_values(): void
    {
        $this->signInAsOwner();
        $work = Call::factory()->done()->create(['tags' => ['pekerjaan']]);
        Call::factory()->done()->create(['tags' => ['keluarga']]);
        $failed = Call::factory()->failed()->create();

        $this->getJson('/api/v1/calls?tag=pekerjaan')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $work->id);
        $this->getJson('/api/v1/calls?status=failed')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $failed->id);
        $this->getJson('/api/v1/calls?tag=rahasia')->assertUnprocessable()->assertJsonValidationErrors('tag');
        $this->getJson('/api/v1/calls?status=hilang')->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->getJson('/api/v1/calls?per_page=51')->assertUnprocessable()->assertJsonValidationErrors('per_page');
    }

    public function test_keyword_search_covers_every_transcript_and_shows_the_matching_line(): void
    {
        $this->signInAsOwner();
        $hit = Call::factory()->done()->create();
        $hit->segments()->createMany([
            ['position' => 0, 'speaker' => 'A', 'start_ms' => 0, 'end_ms' => 1000, 'text' => 'Halo'],
            ['position' => 1, 'speaker' => 'B', 'start_ms' => 1000, 'end_ms' => 3000, 'text' => 'Kirim INVOICE besok ya'],
        ]);
        Call::factory()->done()->create()->segments()->create(['position' => 0, 'speaker' => 'A', 'start_ms' => 0, 'end_ms' => 1000, 'text' => 'Apa kabar']);

        $this->getJson('/api/v1/calls?q=invoice')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $hit->id)
            ->assertJsonPath('data.0.match', 'Kirim INVOICE besok ya');
    }

    public function test_the_detail_labels_the_owner_bubbles_and_the_swap_is_saved(): void
    {
        $this->signInAsOwner();
        $call = Call::factory()->done()->create(['me_speaker' => 'B']);
        $call->segments()->createMany([
            ['position' => 0, 'speaker' => 'A', 'start_ms' => 0, 'end_ms' => 1000, 'text' => 'Halo'],
            ['position' => 1, 'speaker' => 'B', 'start_ms' => 1000, 'end_ms' => 2000, 'text' => 'Ya, halo'],
        ]);
        $call->actionItems()->create(['position' => 0, 'description' => 'Kirim berkas']);

        $this->getJson("/api/v1/calls/{$call->id}")
            ->assertOk()
            ->assertJsonPath('data.summary', $call->summary)
            ->assertJsonPath('data.segments.0.mine', false)
            ->assertJsonPath('data.segments.1.mine', true)
            ->assertJsonPath('data.segments.1.start_ms', 1000)
            ->assertJsonPath('data.action_items.0.description', 'Kirim berkas')
            ->assertJsonPath('data.action_items.0.done', false);

        $this->patchJson("/api/v1/calls/{$call->id}/speakers")
            ->assertOk()
            ->assertJsonPath('data.speakers_swapped', true)
            ->assertJsonPath('data.segments.0.mine', true)
            ->assertJsonPath('data.segments.1.mine', false);

        $this->assertTrue($call->refresh()->speakers_swapped);
    }

    public function test_an_unknown_call_answers_404(): void
    {
        $this->signInAsOwner();

        $this->getJson('/api/v1/calls/999')->assertNotFound();
        $this->patchJson('/api/v1/calls/999/speakers')->assertNotFound();
        $this->postJson('/api/v1/calls/999/retry')->assertNotFound();
        $this->deleteJson('/api/v1/calls/999')->assertNotFound();
    }

    public function test_a_failed_call_can_be_queued_again(): void
    {
        $this->signInAsOwner();
        Queue::fake();
        $failed = Call::factory()->failed()->create();

        $this->postJson("/api/v1/calls/{$failed->id}/retry")
            ->assertOk()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.error', null);

        $this->assertSame(CallStatus::Pending, $failed->refresh()->status);
        Queue::assertPushedOn('calls', ProcessCall::class, fn (ProcessCall $job) => $job->callId === $failed->id);
        Queue::assertPushed(ProcessCall::class, 1);
    }

    public function test_a_finished_call_cannot_be_retried(): void
    {
        $this->signInAsOwner();
        Queue::fake();
        $done = Call::factory()->done()->create();

        $this->postJson("/api/v1/calls/{$done->id}/retry")
            ->assertConflict()
            ->assertJsonPath('current_status', 'done');

        $this->assertSame(CallStatus::Done, $done->refresh()->status);
        Queue::assertNothingPushed();
    }

    public function test_a_confirmed_call_stuck_in_pending_for_two_hours_can_be_queued_again(): void
    {
        $this->signInAsOwner();
        Queue::fake();
        $stuck = Call::factory()->create(['stable_at' => now()]);
        $stillUploading = Call::factory()->create(['stable_at' => null]);
        $this->travel(3)->hours();
        $justQueued = Call::factory()->create(['stable_at' => now()]);

        $this->postJson("/api/v1/calls/{$justQueued->id}/retry")->assertConflict()->assertJsonPath('current_status', 'pending');
        $this->postJson("/api/v1/calls/{$stillUploading->id}/retry")->assertConflict();
        Queue::assertNothingPushed();

        $this->postJson("/api/v1/calls/{$stuck->id}/retry")->assertOk()->assertJsonPath('data.status', 'pending');
        Queue::assertPushed(ProcessCall::class, fn (ProcessCall $job) => $job->callId === $stuck->id);
        Queue::assertPushed(ProcessCall::class, 1);

        // The retry restarts the clock, so the same call cannot be queued again right away.
        $this->postJson("/api/v1/calls/{$stuck->id}/retry")->assertConflict();
        Queue::assertPushed(ProcessCall::class, 1);
    }

    public function test_audio_is_streamed_with_range_support(): void
    {
        $this->signInAsOwner();
        Storage::fake('local');
        Storage::disk('local')->put('calls/1.m4a', str_repeat('a', 1000));
        $call = Call::factory()->done()->create(['audio_path' => 'calls/1.m4a']);

        $this->get("/api/v1/calls/{$call->id}/audio")
            ->assertOk()
            ->assertHeader('Accept-Ranges', 'bytes')
            ->assertHeader('Content-Type', 'audio/mp4');

        $this->get("/api/v1/calls/{$call->id}/audio", ['Range' => 'bytes=100-199'])
            ->assertStatus(206)
            ->assertHeader('Content-Range', 'bytes 100-199/1000');
    }

    public function test_deleted_or_missing_audio_is_not_served(): void
    {
        $this->signInAsOwner();
        Storage::fake('local');
        $expired = Call::factory()->done()->create(['audio_deleted_at' => now()]);
        $pending = Call::factory()->create();

        $this->getJson("/api/v1/calls/{$expired->id}/audio")->assertStatus(410)->assertJsonPath('code', 'audio_expired');
        $this->getJson("/api/v1/calls/{$pending->id}/audio")->assertNotFound();
    }

    public function test_action_items_are_checked_on_the_server_and_open_ones_are_listed(): void
    {
        $this->signInAsOwner();
        $call = Call::factory()->done()->create(['contact_name' => 'Budi']);
        $done = $call->actionItems()->create(['position' => 0, 'description' => 'Kirim berkas']);
        $open = $call->actionItems()->create(['position' => 1, 'description' => 'Telepon balik']);

        $this->patchJson("/api/v1/calls/action-items/{$done->id}", ['done' => true])
            ->assertOk()
            ->assertJsonPath('data.done', true);
        $this->assertNotNull($done->refresh()->done_at);

        $this->getJson('/api/v1/calls/action-items')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $open->id)
            ->assertJsonPath('data.0.call.label', 'Budi');

        $this->patchJson("/api/v1/calls/action-items/{$done->id}", ['done' => false])->assertOk();
        $this->assertNull($done->refresh()->done_at);
    }

    public function test_checking_an_action_item_needs_a_boolean_and_an_existing_item(): void
    {
        $this->signInAsOwner();
        $item = Call::factory()->done()->create()->actionItems()->create(['position' => 0, 'description' => 'Kirim berkas']);

        $this->patchJson("/api/v1/calls/action-items/{$item->id}", [])->assertUnprocessable()->assertJsonValidationErrors('done');
        $this->patchJson("/api/v1/calls/action-items/{$item->id}", ['done' => 'mungkin'])->assertUnprocessable();
        $this->patchJson('/api/v1/calls/action-items/999', ['done' => true])->assertNotFound();
    }

    public function test_the_poll_command_only_warns_while_drive_is_not_configured(): void
    {
        config(['services.drive.credentials' => null, 'services.drive.inbox_folder_id' => null]);

        $this->artisan('calls:poll-drive')
            ->expectsOutputToContain('Google Drive belum dikonfigurasi')
            ->assertSuccessful();
    }
}
