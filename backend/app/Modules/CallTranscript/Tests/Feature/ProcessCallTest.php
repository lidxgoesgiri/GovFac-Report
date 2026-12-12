<?php

namespace App\Modules\CallTranscript\Tests\Feature;

use App\Modules\CallTranscript\Enums\CallStatus;
use App\Modules\CallTranscript\Jobs\ProcessCall;
use App\Modules\CallTranscript\Models\Call;
use App\Modules\CallTranscript\Tests\CallTranscriptTestCase as TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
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

    private int $telegramStatus = 200;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.gemini.key' => 'gemini-key',
            'services.gemini.paid_tier' => true,
            'services.gemini.model' => 'gemini-2.5-flash',
            'services.telegram.bot_token' => 'bot-token',
            'services.telegram.chat_id' => '42',
            'app.frontend_url' => 'https://govfac.test',
        ]);
        $this->fakeServiceAccountToken();
        Storage::fake('local');

        $this->geminiAnswer = [
            'segments' => [
                ['speaker' => 'A', 'start_seconds' => 0, 'end_seconds' => 4.2, 'text' => 'Halo, dengan Budi?'],
                ['speaker' => 'B', 'start_seconds' => 4.5, 'end_seconds' => 9.75, 'text' => 'Iya, besok rapat jam sembilan ya.'],
            ],
            'summary' => 'Budi mengingatkan rapat besok pukul sembilan.',
            'action_items' => ['Datang rapat besok pukul 09.00'],
            'tags' => ['pekerjaan', 'janji_temu'],
            'me_speaker' => 'A',
            'me_confidence' => 0.82,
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
                str_starts_with($url, 'https://api.telegram.org/') => Http::response(['ok' => $this->telegramStatus === 200], $this->telegramStatus),
                default => Http::response('unexpected', 500),
            };
        });
    }

    public function test_a_recording_becomes_a_transcript_summary_and_action_items(): void
    {
        $call = $this->stableCall();

        ProcessCall::dispatchSync($call->id);

        $call->refresh();
        $this->assertSame(CallStatus::Done, $call->status);
        $this->assertSame('Budi mengingatkan rapat besok pukul sembilan.', $call->summary);
        $this->assertSame(['pekerjaan', 'janji_temu'], $call->tags);
        $this->assertSame('A', $call->me_speaker);
        $this->assertSame(10, $call->duration_seconds);
        $this->assertNull($call->gemini_file_name, 'the Gemini copy is deleted once the transcript is stored');
        $this->assertSame([[0, 4200, 'A'], [4500, 9750, 'B']], $call->segments->map(fn ($s) => [$s->start_ms, $s->end_ms, $s->speaker])->all());
        $this->assertSame(['Datang rapat besok pukul 09.00'], $call->actionItems->pluck('description')->all());
        Storage::disk('local')->assertExists($call->audio_path);
        $this->assertSame('AUDIO-BYTES', Storage::disk('local')->get($call->audio_path));
    }

    public function test_audio_goes_through_the_files_api_with_a_response_schema_and_the_key_in_a_header(): void
    {
        ProcessCall::dispatchSync($this->stableCall()->id);

        Http::assertSent(fn (Request $request) => $request->url() === 'https://generativelanguage.googleapis.com/upload/v1beta/files'
            && $request->header('X-Goog-Upload-Protocol') === ['resumable']
            && $request->header('X-Goog-Upload-Header-Content-Type') === ['audio/mp4']);
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), 'models/gemini-2.5-flash:generateContent')
            && $request['contents'][0]['parts'][0]['file_data']['file_uri'] === 'https://generativelanguage.googleapis.com/v1beta/files/abc'
            && $request['generationConfig']['responseMimeType'] === 'application/json'
            && isset($request['generationConfig']['responseSchema']['properties']['one_sided']));
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'gemini-key'));
        Http::assertSent(fn (Request $request) => str_contains($request->url(), 'generativelanguage') && $request->header('x-goog-api-key') === ['gemini-key']);
    }

    public function test_telegram_only_gets_a_pointer_to_the_dashboard(): void
    {
        $call = $this->stableCall();

        ProcessCall::dispatchSync($call->id);

        Http::assertSent(function (Request $request) use ($call) {
            if (! str_starts_with($request->url(), 'https://api.telegram.org/botbot-token/sendMessage')) {
                return false;
            }

            return $request['chat_id'] === '42'
                && $request['text'] === "Rangkuman siap\n+6281234567890\n".'https://govfac.test/calls/'.$call->id
                && ! str_contains($request['text'], 'rapat');
        });
    }

    public function test_a_failed_telegram_message_does_not_fail_the_call(): void
    {
        $this->telegramStatus = 500;
        $call = $this->stableCall();

        ProcessCall::dispatchSync($call->id);

        $this->assertSame(CallStatus::Done, $call->refresh()->status);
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

    public function test_audio_is_never_sent_while_the_paid_tier_is_not_confirmed(): void
    {
        config(['services.gemini.paid_tier' => false]);
        $call = $this->stableCall();

        $this->assertJobFails(fn () => ProcessCall::dispatchSync($call->id), 'paid tier');

        $this->assertSame(CallStatus::Failed, $call->refresh()->status);
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'generativelanguage'));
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
