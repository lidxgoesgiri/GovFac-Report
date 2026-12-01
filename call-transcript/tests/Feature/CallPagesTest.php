<?php

namespace Tests\Feature;

use App\Enums\CallStatus;
use App\Jobs\ProcessCall;
use App\Models\Call;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class CallPagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->signInAsOwner();
    }

    public function test_the_feed_lists_the_newest_call_first_with_its_summary(): void
    {
        $older = Call::factory()->done()->create(['called_at' => now()->subDay(), 'contact_name' => 'Ibu']);
        $newer = Call::factory()->done()->create(['called_at' => now(), 'summary' => 'Membahas jadwal rapat.']);

        $this->get('/calls')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('calls/index')
            ->has('calls.data', 2)
            ->where('calls.data.0.id', $newer->id)
            ->where('calls.data.0.excerpt', 'Membahas jadwal rapat.')
            ->where('calls.data.0.tags', ['pekerjaan'])
            ->where('calls.data.1.label', 'Ibu')
            ->where('calls.data.1.id', $older->id));
    }

    public function test_the_feed_is_paginated(): void
    {
        Call::factory()->count(21)->create();

        $this->get('/calls')->assertInertia(fn (AssertableInertia $page) => $page
            ->has('calls.data', 20)
            ->where('calls.last_page', 2));
    }

    public function test_the_feed_filters_by_tag_and_status(): void
    {
        $work = Call::factory()->done()->create(['tags' => ['pekerjaan']]);
        Call::factory()->done()->create(['tags' => ['keluarga']]);
        $failed = Call::factory()->failed()->create();

        $this->get('/calls?tag=pekerjaan')->assertInertia(fn (AssertableInertia $page) => $page
            ->has('calls.data', 1)->where('calls.data.0.id', $work->id));
        $this->get('/calls?status=failed')->assertInertia(fn (AssertableInertia $page) => $page
            ->has('calls.data', 1)->where('calls.data.0.id', $failed->id));
        $this->get('/calls?tag=rahasia')->assertSessionHasErrors('tag');
    }

    public function test_keyword_search_covers_every_transcript_and_shows_the_matching_line(): void
    {
        $hit = Call::factory()->done()->create();
        $hit->segments()->createMany([
            ['position' => 0, 'speaker' => 'A', 'start_ms' => 0, 'end_ms' => 1000, 'text' => 'Halo'],
            ['position' => 1, 'speaker' => 'B', 'start_ms' => 1000, 'end_ms' => 3000, 'text' => 'Kirim INVOICE besok ya'],
        ]);
        Call::factory()->done()->create()->segments()->create(['position' => 0, 'speaker' => 'A', 'start_ms' => 0, 'end_ms' => 1000, 'text' => 'Apa kabar']);

        $this->get('/calls?q=invoice')->assertInertia(fn (AssertableInertia $page) => $page
            ->has('calls.data', 1)
            ->where('calls.data.0.id', $hit->id)
            ->where('calls.data.0.match', 'Kirim INVOICE besok ya'));
    }

    public function test_the_detail_shows_bubbles_labelled_for_the_owner_and_the_swap_is_saved(): void
    {
        $call = Call::factory()->done()->create(['me_speaker' => 'B']);
        $call->segments()->createMany([
            ['position' => 0, 'speaker' => 'A', 'start_ms' => 0, 'end_ms' => 1000, 'text' => 'Halo'],
            ['position' => 1, 'speaker' => 'B', 'start_ms' => 1000, 'end_ms' => 2000, 'text' => 'Ya, halo'],
        ]);

        $this->get("/calls/{$call->id}")->assertInertia(fn (AssertableInertia $page) => $page
            ->component('calls/show')
            ->where('call.summary', $call->summary)
            ->where('call.segments.0.mine', false)
            ->where('call.segments.1.mine', true)
            ->where('call.segments.1.start_ms', 1000));

        $this->patch("/calls/{$call->id}/speakers")->assertRedirect();

        $this->assertTrue($call->refresh()->speakers_swapped);
        $this->get("/calls/{$call->id}")->assertInertia(fn (AssertableInertia $page) => $page
            ->where('call.segments.0.mine', true)
            ->where('call.segments.1.mine', false));
    }

    public function test_action_items_are_checked_on_the_server_and_open_ones_are_listed(): void
    {
        $call = Call::factory()->done()->create();
        $open = $call->actionItems()->create(['position' => 0, 'description' => 'Kirim proposal']);
        $done = $call->actionItems()->create(['position' => 1, 'description' => 'Telepon balik']);

        $this->patch("/action-items/{$done->id}", ['done' => true])->assertRedirect();
        $this->assertNotNull($done->refresh()->done_at);

        $this->get('/action-items')->assertInertia(fn (AssertableInertia $page) => $page
            ->component('action-items/index')
            ->has('items', 1)
            ->where('items.0.id', $open->id)
            ->where('items.0.call.id', $call->id));

        $this->patch("/action-items/{$done->id}", ['done' => false]);
        $this->assertNull($done->refresh()->done_at);
    }

    public function test_a_failed_call_can_be_queued_again(): void
    {
        Queue::fake();
        $failed = Call::factory()->failed()->create();
        $done = Call::factory()->done()->create();

        $this->post("/calls/{$failed->id}/retry")->assertRedirect();
        $this->post("/calls/{$done->id}/retry");

        $this->assertSame(CallStatus::Pending, $failed->refresh()->status);
        $this->assertNull($failed->error_message);
        $this->assertSame(CallStatus::Done, $done->refresh()->status);
        Queue::assertPushed(ProcessCall::class, fn (ProcessCall $job) => $job->callId === $failed->id);
        Queue::assertPushed(ProcessCall::class, 1);
    }

    public function test_audio_is_streamed_with_range_support(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('calls/1.m4a', str_repeat('a', 1000));
        $call = Call::factory()->done()->create(['audio_path' => 'calls/1.m4a']);

        $this->get("/calls/{$call->id}/audio")
            ->assertOk()
            ->assertHeader('Accept-Ranges', 'bytes')
            ->assertHeader('Content-Type', 'audio/mp4');

        $this->get("/calls/{$call->id}/audio", ['Range' => 'bytes=100-199'])
            ->assertStatus(206)
            ->assertHeader('Content-Range', 'bytes 100-199/1000');
    }

    public function test_deleted_or_missing_audio_is_not_served(): void
    {
        Storage::fake('local');
        $expired = Call::factory()->done()->create(['audio_deleted_at' => now()]);
        $pending = Call::factory()->create();

        $this->get("/calls/{$expired->id}/audio")->assertStatus(410);
        $this->get("/calls/{$pending->id}/audio")->assertNotFound();
    }
}
