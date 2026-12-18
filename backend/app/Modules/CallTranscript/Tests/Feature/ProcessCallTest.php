<?php

namespace App\Modules\CallTranscript\Tests\Feature;

use App\Modules\Auth\Models\User;
use App\Modules\CallTranscript\Enums\CallCategory;
use App\Modules\CallTranscript\Enums\CallStatus;
use App\Modules\CallTranscript\Events\CallProcessed;
use App\Modules\CallTranscript\Jobs\ProcessCall;
use App\Modules\CallTranscript\Models\Call;
use App\Modules\CallTranscript\Tests\CallTranscriptTestCase as TestCase;
use App\Modules\Notification\Listeners\NotifyAdminsOfProcessedCall;
use App\Modules\Report\Models\Tag;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class ProcessCallTest extends TestCase
{
    use RefreshDatabase;

    private const UPLOAD_URL = 'https://generativelanguage.googleapis.com/upload/v1beta/files?upload_id=session-1&upload_protocol=resumable';

    /** @var array<string, mixed> what Gemini answers */
    private array $geminiAnswer;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.gemini.key' => 'gemini-key',
            'services.gemini.paid_tier' => true,
            'services.gemini.allow_free_tier' => false,
            'services.gemini.model' => 'gemini-2.5-flash',
        ]);
        $this->fakeServiceAccountToken();
        Storage::fake('local');

        Tag::query()->create(['name' => 'jalan-rusak']);
        Tag::query()->create(['name' => 'lampu-jalan']);

        $this->geminiAnswer = [
            'segments' => [
                ['speaker' => 'petugas', 'start_seconds' => 0, 'end_seconds' => 4.2, 'text' => 'Halo, layanan hotline Benahi. Ada yang bisa dibantu?'],
                ['speaker' => 'penelepon', 'start_seconds' => 4.5, 'end_seconds' => 9.75, 'text' => 'Iya, jalan di depan pasar berlubang parah dan lampu jalan mati.'],
            ],
            'suggested_title' => 'Jalan berlubang dan lampu jalan mati di depan pasar',
            'summary' => "- Penelepon melaporkan jalan berlubang di depan pasar.\n- Lampu jalan di lokasi juga padam sehingga membahayakan pengguna jalan.",
            'category' => 'facility_report',
            'suggested_tags' => ['jalan-rusak', 'lampu-jalan'],
            'action_items' => ['Buat laporan fasilitas umum untuk ditindaklanjuti'],
            'speaker_confidence' => 0.88,
            'one_sided' => false,
        ];

        Http::fake(function (Request $request) {
            $url = $request->url();

            return match (true) {
                str_starts_with($url, 'https://www.googleapis.com/drive/v3/files/') => Http::response('AUDIO-BYTES'),
                $url === 'https://generativelanguage.googleapis.com/upload/v1beta/files' => Http::response([], 200, ['X-Goog-Upload-URL' => self::UPLOAD_URL]),
                $url === self::UPLOAD_URL => Http::response(['file' => [
                    'name' => 'files/abc', 'uri' => 'https://generativelanguage.googleapis.com/v1beta/files/abc', 'state' => 'ACTIVE',
                ]]),
                str_ends_with($url, ':generateContent') => Http::response(['candidates' => [
                    ['content' => ['parts' => [['text' => json_encode($this->geminiAnswer)]]]],
                ]]),
                $request->method() === 'DELETE' && str_ends_with($url, '/v1beta/files/abc') => Http::response([]),
                default => Http::response('unexpected', 500),
            };
        });
    }

    public function test_a_recording_becomes_a_hotline_transcript_with_title_summary_category_and_tags(): void
    {
        $call = $this->stableCall();

        ProcessCall::dispatchSync($call->id);

        $call->refresh();
        $this->assertSame(CallStatus::Done, $call->status);
        $this->assertSame('Jalan berlubang dan lampu jalan mati di depan pasar', $call->suggested_title);
        $this->assertSame("- Penelepon melaporkan jalan berlubang di depan pasar.\n- Lampu jalan di lokasi juga padam sehingga membahayakan pengguna jalan.", $call->summary);
        $this->assertSame(CallCategory::FacilityReport, $call->category);
        $this->assertSame(['jalan-rusak', 'lampu-jalan'], $call->suggested_tags);
        $this->assertSame(0.88, $call->me_confidence);
        $this->assertSame(10, $call->duration_seconds);
        $this->assertNull($call->gemini_file_name, 'the Gemini copy is deleted once the transcript is stored');
        $this->assertSame(
            [[0, 4200, 'petugas'], [4500, 9750, 'penelepon']],
            $call->segments->map(fn ($s) => [$s->start_ms, $s->end_ms, $s->speaker])->all(),
        );
        $this->assertSame(['Buat laporan fasilitas umum untuk ditindaklanjuti'], $call->actionItems->pluck('description')->all());
        Storage::disk('local')->assertExists($call->audio_path);
        $this->assertSame('AUDIO-BYTES', Storage::disk('local')->get($call->audio_path));
    }

    public function test_audio_goes_through_the_files_api_with_hotline_schema_and_tags_from_database(): void
    {
        ProcessCall::dispatchSync($this->stableCall()->id);

        Http::assertSent(fn (Request $request) => $request->url() === 'https://generativelanguage.googleapis.com/upload/v1beta/files'
            && $request->header('X-Goog-Upload-Protocol') === ['resumable']
            && $request->header('X-Goog-Upload-Header-Content-Type') === ['audio/mp4']);
        Http::assertSent(function (Request $request): bool {
            if (! str_ends_with($request->url(), 'models/gemini-2.5-flash:generateContent')) {
                return false;
            }

            $schema = $request['generationConfig']['responseSchema'];

            return $request['contents'][0]['parts'][0]['file_data']['file_uri'] === 'https://generativelanguage.googleapis.com/v1beta/files/abc'
                && $request['generationConfig']['responseMimeType'] === 'application/json'
                && $schema['properties']['segments']['items']['properties']['speaker']['enum'] === ['petugas', 'penelepon']
                && $schema['properties']['category']['enum'] === ['facility_report', 'information', 'complaint_other', 'not_relevant']
                && $schema['properties']['suggested_tags']['items']['enum'] === ['jalan-rusak', 'lampu-jalan']
                && isset($schema['properties']['suggested_title']);
        });
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'gemini-key'));
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'api.telegram.org'));
        Http::assertSent(fn (Request $request) => str_contains($request->url(), 'generativelanguage') && $request->header('x-goog-api-key') === ['gemini-key']);
    }

    public function test_processed_call_notifies_every_admin_via_call_processed_event(): void
    {
        [$firstAdmin, $secondAdmin] = User::factory()->admin()->count(2)->create();
        $citizen = User::factory()->create();
        $government = User::factory()->government()->create();
        $call = $this->stableCall();

        ProcessCall::dispatchSync($call->id);

        foreach ([$firstAdmin, $secondAdmin] as $admin) {
            $notification = $admin->notifications()->sole();
            $this->assertSame('hotline_call_processed', $notification->type);
            $this->assertSame($call->id, $notification->data['call_id']);
            $this->assertSame('facility_report', $notification->data['category']);
            $this->assertSame('+62812****7890', $notification->data['masked_phone_number']);
            $this->assertSame('Jalan berlubang dan lampu jalan mati di depan pasar', $notification->data['suggested_title']);
        }

        $this->assertSame(0, $citizen->notifications()->count());
        $this->assertSame(0, $government->notifications()->count());
    }

    public function test_call_processed_listener_is_registered(): void
    {
        Event::fake();

        Event::assertListening(CallProcessed::class, NotifyAdminsOfProcessedCall::class);
    }

    public function test_an_answer_that_breaks_the_schema_fails_the_call_and_stores_nothing(): void
    {
        unset($this->geminiAnswer['summary']);
        $this->geminiAnswer['segments'][1]['speaker'] = 'C';
        $call = $this->stableCall();

        $this->assertJobFails(fn () => ProcessCall::dispatchSync($call->id), 'tidak sesuai schema');

        $call->refresh();
        $this->assertSame(CallStatus::Failed, $call->status);
        $this->assertStringContainsString('tidak sesuai schema', $call->error_message);
        $this->assertCount(0, $call->segments);
    }

    public function test_an_unknown_suggested_tag_outside_tags_table_breaks_the_schema(): void
    {
        $this->geminiAnswer['suggested_tags'] = ['tag-tidak-ada'];
        $call = $this->stableCall();

        $this->assertJobFails(fn () => ProcessCall::dispatchSync($call->id), 'tidak sesuai schema');

        $this->assertSame(CallStatus::Failed, $call->refresh()->status);
    }

    public function test_audio_is_never_sent_while_paid_tier_and_allow_free_tier_are_both_false(): void
    {
        config([
            'services.gemini.paid_tier' => false,
            'services.gemini.allow_free_tier' => false,
        ]);
        $call = $this->stableCall();

        $this->assertJobFails(fn () => ProcessCall::dispatchSync($call->id), 'GEMINI_ALLOW_FREE_TIER=true');

        $this->assertSame(CallStatus::Failed, $call->refresh()->status);
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'generativelanguage'));
    }

    public function test_audio_is_allowed_on_free_tier_when_allow_free_tier_is_enabled(): void
    {
        config([
            'services.gemini.paid_tier' => false,
            'services.gemini.allow_free_tier' => true,
        ]);
        $call = $this->stableCall();

        ProcessCall::dispatchSync($call->id);

        $this->assertSame(CallStatus::Done, $call->refresh()->status);
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), ':generateContent'));
    }

    public function test_a_format_gemini_cannot_read_fails_with_a_clear_message(): void
    {
        $call = $this->stableCall(['file_name' => '2026-11-29_19-30_+6281234567890.amr']);

        $this->assertJobFails(fn () => ProcessCall::dispatchSync($call->id), 'M4A');

        $this->assertStringContainsString('M4A', $call->refresh()->error_message);
    }

    public function test_a_second_job_for_a_call_another_job_took_does_nothing(): void
    {
        $call = $this->stableCall(['status' => CallStatus::Processing]);

        ProcessCall::dispatchSync($call->id);

        Http::assertNothingSent();
        $this->assertSame(CallStatus::Processing, $call->refresh()->status);
    }

    public function test_a_late_failure_does_not_overwrite_a_finished_call(): void
    {
        $call = $this->stableCall(['status' => CallStatus::Done]);

        // What the worker reports when the last attempt timed out after the transcript was stored.
        (new ProcessCall($call->id))->failed(new RuntimeException('Job melewati batas waktu.'));

        $call->refresh();
        $this->assertSame(CallStatus::Done, $call->status);
        $this->assertNull($call->error_message);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function stableCall(array $attributes = []): Call
    {
        return Call::factory()->create([
            'file_name' => '2026-11-29_19-30_+6281234567890.m4a',
            'phone_number' => '+6281234567890',
            'stable_at' => now(),
            ...$attributes,
        ]);
    }

    private function assertJobFails(callable $dispatch, string $message): void
    {
        try {
            $dispatch();
        } catch (Throwable $exception) {
            $this->assertInstanceOf(RuntimeException::class, $exception);
            $this->assertStringContainsString($message, $exception->getMessage());

            return;
        }

        $this->fail('The job should have failed.');
    }
}
