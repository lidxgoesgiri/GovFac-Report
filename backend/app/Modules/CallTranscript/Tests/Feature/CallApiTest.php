<?php

namespace App\Modules\CallTranscript\Tests\Feature;

use App\Modules\Auth\Models\User;
use App\Modules\CallTranscript\Enums\CallCategory;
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
    public static function adminOnlyEndpoints(): array
    {
        return [
            'feed' => ['GET', '/api/v1/admin/calls'],
            'detail' => ['GET', '/api/v1/admin/calls/1'],
            'audio' => ['GET', '/api/v1/admin/calls/1/audio'],
            'retry' => ['POST', '/api/v1/admin/calls/1/retry'],
            'convert to report' => ['POST', '/api/v1/admin/calls/1/report'],
            'swap speakers' => ['PATCH', '/api/v1/admin/calls/1/speakers'],
            'delete' => ['DELETE', '/api/v1/admin/calls/1'],
            'open action items' => ['GET', '/api/v1/admin/calls/action-items'],
            'check action item' => ['PATCH', '/api/v1/admin/calls/action-items/1'],
        ];
    }

    #[DataProvider('adminOnlyEndpoints')]
    public function test_guests_get_401(string $method, string $uri): void
    {
        Call::factory()->create();

        $this->json($method, $uri)->assertUnauthorized();
    }

    #[DataProvider('adminOnlyEndpoints')]
    public function test_citizens_get_403(string $method, string $uri): void
    {
        Call::factory()->create();

        $this->actingAs(User::factory()->create(), 'api')
            ->json($method, $uri)
            ->assertForbidden();
    }

    #[DataProvider('adminOnlyEndpoints')]
    public function test_government_users_get_403(string $method, string $uri): void
    {
        Call::factory()->create();

        $this->actingAs(User::factory()->government()->create(), 'api')
            ->json($method, $uri)
            ->assertForbidden();
    }

    public function test_any_admin_can_access_hotline_calls(): void
    {
        $firstAdmin = User::factory()->admin()->create();
        $secondAdmin = User::factory()->admin()->create();
        Call::factory()->done()->create();

        $this->actingAs($firstAdmin, 'api')->getJson('/api/v1/admin/calls')->assertOk()->assertJsonCount(1, 'data');
        $this->actingAs($secondAdmin, 'api')->getJson('/api/v1/admin/calls')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_the_feed_lists_newest_calls_first_with_masked_phone_numbers(): void
    {
        $this->signInAsAdmin();
        $older = Call::factory()->done()->create([
            'called_at' => now()->subDay(),
            'phone_number' => '+6281234565678',
            'suggested_title' => null,
            'contact_name' => null,
        ]);
        $newer = Call::factory()->done()->create([
            'called_at' => now(),
            'phone_number' => '+6281398761234',
            'suggested_title' => 'Lampu jalan padam di Jl. Merdeka',
            'category' => CallCategory::FacilityReport,
            'suggested_tags' => ['lampu-jalan'],
        ]);

        $this->getJson('/api/v1/admin/calls')
            ->assertOk()
            ->assertJsonPath('data.0.id', $newer->id)
            ->assertJsonPath('data.0.label', 'Lampu jalan padam di Jl. Merdeka')
            ->assertJsonPath('data.0.suggested_title', 'Lampu jalan padam di Jl. Merdeka')
            ->assertJsonPath('data.0.phone_number', '+62813****1234')
            ->assertJsonPath('data.0.category', 'facility_report')
            ->assertJsonPath('data.0.suggested_tags', ['lampu-jalan'])
            ->assertJsonPath('data.0.excerpt', $newer->summary)
            ->assertJsonPath('data.0.match', null)
            ->assertJsonPath('data.1.id', $older->id)
            ->assertJsonPath('data.1.phone_number', '+62812****5678')
            ->assertJsonPath('data.1.label', '+62812****5678')
            ->assertJsonPath('meta.total', 2);
    }

    public function test_the_feed_is_paginated(): void
    {
        $this->signInAsAdmin();
        Call::factory()->count(3)->create();

        $this->getJson('/api/v1/admin/calls?per_page=2')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.last_page', 2);
    }

    public function test_the_feed_filters_by_category_tag_and_status_and_rejects_unknown_values(): void
    {
        $this->signInAsAdmin();
        $facility = Call::factory()->done()->create([
            'category' => CallCategory::FacilityReport,
            'suggested_tags' => ['jalan-rusak'],
        ]);
        $info = Call::factory()->done()->create([
            'category' => CallCategory::Information,
            'suggested_tags' => ['layanan'],
        ]);
        $failed = Call::factory()->failed()->create();

        $this->getJson('/api/v1/admin/calls?category=facility_report')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $facility->id);

        $this->getJson('/api/v1/admin/calls?tag=layanan')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $info->id);

        $this->getJson('/api/v1/admin/calls?status=failed')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $failed->id);

        $this->getJson('/api/v1/admin/calls?category=rahasia')->assertUnprocessable()->assertJsonValidationErrors('category');
        $this->getJson('/api/v1/admin/calls?status=hilang')->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->getJson('/api/v1/admin/calls?per_page=51')->assertUnprocessable()->assertJsonValidationErrors('per_page');
    }

    public function test_keyword_search_also_covers_titles_and_summaries(): void
    {
        $this->signInAsAdmin();
        $title = Call::factory()->done()->create(['suggested_title' => 'Pembatas jalan roboh di Jl. Mastrip', 'summary' => '- Menutup satu lajur.']);
        $summary = Call::factory()->done()->create(['suggested_title' => 'Laporan jalan', 'summary' => '- Lokasinya di Jl. MASTRIP.']);
        Call::factory()->done()->create();

        $ids = $this->getJson('/api/v1/admin/calls?q=mastrip')->assertOk()->json('data.*.id');

        $this->assertEqualsCanonicalizing([$title->id, $summary->id], $ids);
    }

    public function test_keyword_search_covers_every_transcript_and_shows_the_matching_line(): void
    {
        $this->signInAsAdmin();
        $hit = Call::factory()->done()->create();
        $hit->segments()->createMany([
            ['position' => 0, 'speaker' => 'petugas', 'start_ms' => 0, 'end_ms' => 1000, 'text' => 'Halo, layanan hotline Benahi'],
            ['position' => 1, 'speaker' => 'penelepon', 'start_ms' => 1000, 'end_ms' => 3000, 'text' => 'Ada JEMBATAN retak di dekat pasar'],
        ]);
        Call::factory()->done()->create()->segments()->create(['position' => 0, 'speaker' => 'petugas', 'start_ms' => 0, 'end_ms' => 1000, 'text' => 'Selamat pagi']);

        $this->getJson('/api/v1/admin/calls?q=jembatan')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $hit->id)
            ->assertJsonPath('data.0.match', 'Ada JEMBATAN retak di dekat pasar');
    }

    public function test_the_detail_labels_petugas_and_penelepon_and_the_swap_is_saved(): void
    {
        $this->signInAsAdmin();
        $call = Call::factory()->done()->create([
            'phone_number' => '+6281234565678',
            'suggested_title' => 'Jalan berlubang di depan pasar',
            'category' => CallCategory::FacilityReport,
            'suggested_tags' => ['jalan-rusak'],
        ]);
        $call->segments()->createMany([
            ['position' => 0, 'speaker' => 'petugas', 'start_ms' => 0, 'end_ms' => 1000, 'text' => 'Halo, hotline Benahi'],
            ['position' => 1, 'speaker' => 'penelepon', 'start_ms' => 1000, 'end_ms' => 2000, 'text' => 'Saya mau lapor jalan rusak'],
        ]);
        $call->actionItems()->create(['position' => 0, 'description' => 'Konfirmasi titik lokasi dengan pelapor']);

        $this->getJson("/api/v1/admin/calls/{$call->id}")
            ->assertOk()
            ->assertJsonPath('data.suggested_title', 'Jalan berlubang di depan pasar')
            ->assertJsonPath('data.category', 'facility_report')
            ->assertJsonPath('data.suggested_tags', ['jalan-rusak'])
            ->assertJsonPath('data.phone_number', '+6281234565678')
            ->assertJsonPath('data.masked_phone_number', '+62812****5678')
            ->assertJsonPath('data.summary', $call->summary)
            ->assertJsonPath('data.segments.0.speaker', 'petugas')
            ->assertJsonPath('data.segments.1.speaker', 'penelepon')
            ->assertJsonPath('data.segments.1.start_ms', 1000)
            ->assertJsonPath('data.action_items.0.description', 'Konfirmasi titik lokasi dengan pelapor')
            ->assertJsonPath('data.action_items.0.done', false);

        $this->patchJson("/api/v1/admin/calls/{$call->id}/speakers")
            ->assertOk()
            ->assertJsonPath('data.speakers_swapped', true)
            ->assertJsonPath('data.segments.0.speaker', 'penelepon')
            ->assertJsonPath('data.segments.1.speaker', 'petugas');

        $this->assertTrue($call->refresh()->speakers_swapped);
    }

    public function test_an_unknown_call_answers_404(): void
    {
        $this->signInAsAdmin();

        $this->getJson('/api/v1/admin/calls/999')->assertNotFound();
        $this->patchJson('/api/v1/admin/calls/999/speakers')->assertNotFound();
        $this->postJson('/api/v1/admin/calls/999/retry')->assertNotFound();
        $this->postJson('/api/v1/admin/calls/999/report')->assertNotFound();
        $this->deleteJson('/api/v1/admin/calls/999')->assertNotFound();
    }

    public function test_a_failed_call_can_be_queued_again(): void
    {
        $this->signInAsAdmin();
        Queue::fake();
        $failed = Call::factory()->failed()->create();

        $this->postJson("/api/v1/admin/calls/{$failed->id}/retry")
            ->assertOk()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.error', null);

        $this->assertSame(CallStatus::Pending, $failed->refresh()->status);
        Queue::assertPushedOn('calls', ProcessCall::class, fn (ProcessCall $job) => $job->callId === $failed->id);
        Queue::assertPushed(ProcessCall::class, 1);
    }

    public function test_a_finished_call_cannot_be_retried(): void
    {
        $this->signInAsAdmin();
        Queue::fake();
        $done = Call::factory()->done()->create();

        $this->postJson("/api/v1/admin/calls/{$done->id}/retry")
            ->assertConflict()
            ->assertJsonPath('current_status', 'done');

        $this->assertSame(CallStatus::Done, $done->refresh()->status);
        Queue::assertNothingPushed();
    }

    public function test_a_confirmed_call_stuck_in_pending_for_two_hours_can_be_queued_again(): void
    {
        $this->signInAsAdmin();
        Queue::fake();
        $stuck = Call::factory()->create(['stable_at' => now()]);
        $stillUploading = Call::factory()->create(['stable_at' => null]);
        $this->travel(3)->hours();
        $justQueued = Call::factory()->create(['stable_at' => now()]);

        $this->postJson("/api/v1/admin/calls/{$justQueued->id}/retry")->assertConflict()->assertJsonPath('current_status', 'pending');
        $this->postJson("/api/v1/admin/calls/{$stillUploading->id}/retry")->assertConflict();
        Queue::assertNothingPushed();

        $this->postJson("/api/v1/admin/calls/{$stuck->id}/retry")->assertOk()->assertJsonPath('data.status', 'pending');
        Queue::assertPushed(ProcessCall::class, fn (ProcessCall $job) => $job->callId === $stuck->id);
        Queue::assertPushed(ProcessCall::class, 1);

        // The retry restarts the clock, so the same call cannot be queued again right away.
        $this->postJson("/api/v1/admin/calls/{$stuck->id}/retry")->assertConflict();
        Queue::assertPushed(ProcessCall::class, 1);
    }

    public function test_audio_is_streamed_with_range_support(): void
    {
        $this->signInAsAdmin();
        Storage::fake('local');
        Storage::disk('local')->put('calls/1.m4a', str_repeat('a', 1000));
        $call = Call::factory()->done()->create(['audio_path' => 'calls/1.m4a']);

        $this->get("/api/v1/admin/calls/{$call->id}/audio")
            ->assertOk()
            ->assertHeader('Accept-Ranges', 'bytes')
            ->assertHeader('Content-Type', 'audio/mp4');

        $this->get("/api/v1/admin/calls/{$call->id}/audio", ['Range' => 'bytes=100-199'])
            ->assertStatus(206)
            ->assertHeader('Content-Range', 'bytes 100-199/1000');
    }

    public function test_deleted_or_missing_audio_is_not_served(): void
    {
        $this->signInAsAdmin();
        Storage::fake('local');
        $expired = Call::factory()->done()->create(['audio_deleted_at' => now()]);
        $pending = Call::factory()->create();

        $this->getJson("/api/v1/admin/calls/{$expired->id}/audio")->assertStatus(410)->assertJsonPath('code', 'audio_expired');
        $this->getJson("/api/v1/admin/calls/{$pending->id}/audio")->assertNotFound();
    }

    public function test_action_items_are_checked_on_the_server_and_open_ones_are_listed(): void
    {
        $admin = $this->signInAsAdmin();
        $call = Call::factory()->done()->create([
            'suggested_title' => 'Saluran air tersumbat',
            'phone_number' => '+6281234565678',
        ]);
        $done = $call->actionItems()->create(['position' => 0, 'description' => 'Kirim berkas']);
        $open = $call->actionItems()->create(['position' => 1, 'description' => 'Telepon balik']);

        $this->patchJson("/api/v1/admin/calls/action-items/{$done->id}", ['done' => true])
            ->assertOk()
            ->assertJsonPath('data.done', true)
            ->assertJsonPath('data.done_by.name', $admin->name);
        $this->assertNotNull($done->refresh()->done_at);

        $this->getJson("/api/v1/admin/calls/{$call->id}")
            ->assertOk()
            ->assertJsonPath('data.action_items.0.done_by.name', $admin->name)
            ->assertJsonPath('data.action_items.1.done_by', null);

        $this->getJson('/api/v1/admin/calls/action-items')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $open->id)
            ->assertJsonPath('data.0.call.label', 'Saluran air tersumbat');

        $this->patchJson("/api/v1/admin/calls/action-items/{$done->id}", ['done' => false])
            ->assertOk()
            ->assertJsonPath('data.done_by', null);
        $this->assertNull($done->refresh()->done_at);
        $this->assertNull($done->done_by);
    }

    public function test_checking_an_action_item_needs_a_boolean_and_an_existing_item(): void
    {
        $this->signInAsAdmin();
        $item = Call::factory()->done()->create()->actionItems()->create(['position' => 0, 'description' => 'Kirim berkas']);

        $this->patchJson("/api/v1/admin/calls/action-items/{$item->id}", [])->assertUnprocessable()->assertJsonValidationErrors('done');
        $this->patchJson("/api/v1/admin/calls/action-items/{$item->id}", ['done' => 'mungkin'])->assertUnprocessable();
        $this->patchJson('/api/v1/admin/calls/action-items/999', ['done' => true])->assertNotFound();
    }

    public function test_the_poll_command_only_warns_while_drive_is_not_configured(): void
    {
        config(['services.drive.credentials' => null, 'services.drive.inbox_folder_id' => null]);

        $this->artisan('calls:poll-drive')
            ->expectsOutputToContain('Google Drive belum dikonfigurasi')
            ->assertSuccessful();
    }

    public function test_an_item_checked_twice_keeps_the_first_admin(): void
    {
        $first = $this->signInAsAdmin();
        $item = Call::factory()->done()->create()->actionItems()->create(['position' => 0, 'description' => 'Kirim berkas']);
        $this->patchJson("/api/v1/admin/calls/action-items/{$item->id}", ['done' => true])->assertOk();

        $this->signInAsAdmin();
        $this->patchJson("/api/v1/admin/calls/action-items/{$item->id}", ['done' => true])
            ->assertOk()
            ->assertJsonPath('data.done_by.id', $first->id);
    }

    public function test_the_feed_filters_by_whole_days_in_jakarta(): void
    {
        $this->signInAsAdmin();
        // 00:30 on 20 December in Jakarta is still 19 December in UTC.
        $early = Call::factory()->create(['called_at' => '2026-12-19 17:30:00']);
        $late = Call::factory()->create(['called_at' => '2026-12-20 16:59:59']);
        $nextDay = Call::factory()->create(['called_at' => '2026-12-20 17:00:00']);

        $this->getJson('/api/v1/admin/calls?from=2026-12-20&to=2026-12-20')
            ->assertOk()
            ->assertJsonPath('data.*.id', [$late->id, $early->id]);

        $this->getJson('/api/v1/admin/calls?from=2026-12-21')
            ->assertOk()
            ->assertJsonPath('data.*.id', [$nextDay->id]);

        $this->getJson('/api/v1/admin/calls?from=2026-12-21&to=2026-12-20')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('to');
    }
}
