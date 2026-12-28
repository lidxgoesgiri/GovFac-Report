<?php

namespace App\Modules\AiValidation\Tests\Feature;

use App\Modules\AiValidation\Contracts\AiValidator;
use App\Modules\AiValidation\Contracts\AiVerdict;
use App\Modules\AiValidation\Events\AiValidationUpdated;
use App\Modules\AiValidation\Models\AiValidation;
use App\Modules\AiValidation\Services\ClaudeAiValidator;
use App\Modules\AiValidation\Services\RuleBasedAiValidator;
use App\Modules\AiValidation\Support\PhotoOrigin;
use App\Modules\Auth\Models\User;
use App\Modules\Report\Events\ReportSubmitted;
use App\Modules\Report\Models\Report;
use App\Modules\Report\Models\ReportPhoto;
use App\Modules\Report\Models\Tag;
use App\Modules\Shared\Enums\Criticality;
use App\Modules\Shared\Enums\ReportStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Tests\TestCase;

class ClaudeAiValidatorTest extends TestCase
{
    use RefreshDatabase;

    private const ENDPOINT = 'https://api.anthropic.com/v1/messages';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.ai_validation.driver' => 'claude',
            'services.anthropic.key' => 'test-anthropic-key',
            'services.anthropic.model' => 'claude-haiku-5-5',
            'services.anthropic.version' => '2026-10-21',
            'services.gemini.key' => 'test-gemini-key',
            'filesystems.default' => 'public',
        ]);
        Storage::fake('public');
        // Nothing may reach the real Anthropic API from a test.
        Http::preventStrayRequests();
    }

    /**
     * @param  array<string, mixed>|string  $answer  the JSON Claude writes, or raw text
     * @param  list<array<string, mixed>>  $leadingBlocks  optional content blocks before the text block (e.g. thinking)
     */
    private function fakeAnswer(array|string $answer, array $leadingBlocks = []): void
    {
        $text = is_string($answer) ? $answer : json_encode(['photo_origin' => 'camera', ...$answer]);

        Http::fake(['api.anthropic.com/*' => Http::response([
            'id' => 'msg_test',
            'type' => 'message',
            'role' => 'assistant',
            'content' => [...$leadingBlocks, ['type' => 'text', 'text' => $text]],
            'stop_reason' => 'end_turn',
        ])]);
    }

    /**
     * @param  list<int>  $sizes  the stored size of each photo; the files themselves stay tiny
     */
    private function report(array $sizes = [100]): Report
    {
        $report = Report::factory()->status(ReportStatus::AiValidation)->create([
            'title' => 'Jalan berlubang di depan pasar',
            'description' => 'Lubang selebar setengah lajur, sering tergenang saat hujan.',
        ]);

        foreach ($sizes as $order => $size) {
            $path = "reports/{$report->id}/foto-{$order}.jpg";
            Storage::disk('public')->put($path, "foto-{$order}");
            ReportPhoto::create([
                'report_id' => $report->id,
                'path' => $path,
                'mime' => 'image/jpeg',
                'size' => $size,
                'sort_order' => $order,
            ]);
        }

        return $report;
    }

    public function test_claude_is_used_by_default_even_when_gemini_key_is_present(): void
    {
        $this->assertInstanceOf(ClaudeAiValidator::class, app(AiValidator::class));

        // Without an Anthropic key, report validation stays rule-based instead of calling Gemini (reserved for transcripts).
        config(['services.anthropic.key' => null]);

        $this->assertInstanceOf(RuleBasedAiValidator::class, app(AiValidator::class));

        // Explicit rule_based driver overrides an active Anthropic key.
        config([
            'services.anthropic.key' => 'test-anthropic-key',
            'services.ai_validation.driver' => 'rule_based',
        ]);

        $this->assertInstanceOf(RuleBasedAiValidator::class, app(AiValidator::class));
    }

    public function test_photos_and_text_go_to_claude_with_structured_output_schema(): void
    {
        $this->fakeAnswer(['verdict' => 'pass', 'score' => 0.92, 'criticality' => 'high', 'reasons' => []]);

        $result = app(AiValidator::class)->validate($this->report([100, 100]));

        $this->assertSame(AiVerdict::Pass, $result->verdict);
        $this->assertSame(Criticality::High, $result->criticality);
        $this->assertSame(0.92, $result->score);
        $this->assertSame('claude-haiku-5-5', $result->model);

        Http::assertSent(function (Request $request): bool {
            $content = $request['messages'][0]['content'];

            return $request->url() === self::ENDPOINT
                && $request->hasHeader('Authorization', 'Bearer test-anthropic-key')
                && $request->hasHeader('anthropic-version', '2026-10-21')
                && ! $request->hasHeader('x-api-key')
                && ! array_key_exists('temperature', $request->data())
                && $request['model'] === 'claude-haiku-5-5'
                && $content[0] === [
                    'type' => 'image',
                    'source' => ['type' => 'base64', 'media_type' => 'image/jpeg', 'data' => base64_encode('foto-0')],
                ]
                && $content[1]['source']['data'] === base64_encode('foto-1')
                && $content[2]['type'] === 'text'
                && str_contains($content[2]['text'], 'Jalan berlubang di depan pasar')
                && $request['output_config']['format'] === [
                    'type' => 'json_schema',
                    'schema' => ClaudeAiValidator::schema(),
                ]
                && $request['output_config']['effort'] === 'low';
        });
    }

    public function test_effort_is_omitted_for_models_that_do_not_support_it(): void
    {
        config(['services.anthropic.model' => 'claude-haiku-4-5']);
        $this->fakeAnswer(['verdict' => 'pass', 'score' => 0.85, 'criticality' => 'medium', 'reasons' => []]);

        app(AiValidator::class)->validate($this->report());

        Http::assertSent(fn (Request $request): bool => $request['model'] === 'claude-haiku-4-5'
            && ! array_key_exists('effort', $request['output_config']));
    }

    public function test_thinking_blocks_before_text_block_are_ignored(): void
    {
        $this->fakeAnswer(
            ['verdict' => 'pass', 'score' => 0.91, 'criticality' => 'medium', 'reasons' => []],
            [['type' => 'thinking', 'thinking' => 'Memeriksa foto kerusakan jalan...']],
        );

        $result = app(AiValidator::class)->validate($this->report());

        $this->assertSame(AiVerdict::Pass, $result->verdict);
        $this->assertSame(0.91, $result->score);
    }

    public function test_photos_exceeding_per_image_or_total_budget_are_left_out_and_mentioned(): void
    {
        $this->fakeAnswer(['verdict' => 'pass', 'score' => 0.8, 'criticality' => 'medium', 'reasons' => []]);
        $threePointEightMb = 3_800_000;
        $fourPointFiveMb = 4_500_000;

        // First photo exceeds per-image raw cap (4.5 MB -> > 5 MB base64); next 3 fit within 14 MB; 5th pushes over 14 MB.
        app(AiValidator::class)->validate($this->report([
            $fourPointFiveMb,
            $threePointEightMb,
            $threePointEightMb,
            $threePointEightMb,
            $threePointEightMb,
        ]));

        Http::assertSent(function (Request $request): bool {
            $content = $request['messages'][0]['content'];
            $textBlock = $content[array_key_last($content)];

            return count($content) === 4 && str_contains($textBlock['text'], '2 foto lain tidak disertakan');
        });
    }

    /**
     * @return array<string, array{string}>
     */
    public static function answersOutsideTheSchema(): array
    {
        return [
            'not JSON' => ['bukan json'],
            'no photo origin' => [json_encode(['verdict' => 'pass', 'score' => 0.5, 'criticality' => 'low', 'reasons' => []])],
            'unknown verdict' => [json_encode(['photo_origin' => 'camera', 'verdict' => 'maybe', 'score' => 0.5, 'criticality' => 'low', 'reasons' => []])],
            'score above 1' => [json_encode(['photo_origin' => 'camera', 'verdict' => 'pass', 'score' => 1.5, 'criticality' => 'low', 'reasons' => []])],
            'no criticality' => [json_encode(['photo_origin' => 'camera', 'verdict' => 'pass', 'score' => 0.5, 'reasons' => []])],
            'six reasons' => [json_encode(['photo_origin' => 'camera', 'verdict' => 'flag', 'score' => 0.5, 'criticality' => 'low', 'reasons' => ['a', 'b', 'c', 'd', 'e', 'f']])],
            'fail without a reason' => [json_encode(['photo_origin' => 'camera', 'verdict' => 'fail', 'score' => 0.9, 'criticality' => 'low', 'reasons' => ['  ']])],
        ];
    }

    #[DataProvider('answersOutsideTheSchema')]
    public function test_an_answer_outside_the_schema_counts_as_a_failed_attempt(string $text): void
    {
        $this->fakeAnswer($text);

        $this->expectException(RuntimeException::class);

        app(AiValidator::class)->validate($this->report());
    }

    public function test_a_report_refused_by_claude_goes_to_the_admin_as_flag(): void
    {
        Http::fake(['api.anthropic.com/*' => Http::response([
            'id' => 'msg_refusal',
            'type' => 'message',
            'role' => 'assistant',
            'content' => [],
            'stop_reason' => 'refusal',
        ])]);

        $result = app(AiValidator::class)->validate($this->report());

        $this->assertSame(AiVerdict::Flag, $result->verdict);
        $this->assertNotSame([], $result->reasons);
        $this->assertSame('claude-haiku-5-5', $result->model);
    }

    public function test_a_failing_verdict_rejects_the_report_with_the_reasons_from_claude(): void
    {
        $this->fakeAnswer(['verdict' => 'fail', 'score' => 0.88, 'criticality' => 'low', 'reasons' => ['Foto tidak menunjukkan fasilitas umum.']]);
        $report = $this->report();

        ReportSubmitted::dispatch($report);

        $this->assertSame(ReportStatus::Rejected, $report->fresh()->status);

        $validation = AiValidation::query()->sole();
        $this->assertSame('fail', $validation->verdict->value);
        $this->assertSame(0.88, $validation->score);
        $this->assertSame(['Foto tidak menunjukkan fasilitas umum.'], $validation->reasons);
        $this->assertSame('claude-haiku-5-5', $validation->model);
    }

    public function test_an_ai_generated_photo_is_rejected_even_when_the_model_only_flags_it(): void
    {
        $this->fakeAnswer([
            'photo_origin' => 'ai_generated',
            'verdict' => 'flag',
            'score' => 0.9,
            'criticality' => 'high',
            'reasons' => ['Ada tulisan "AI GENERATED" di tengah foto.'],
        ]);
        $report = $this->report();

        ReportSubmitted::dispatch($report);

        $this->assertSame(ReportStatus::Rejected, $report->fresh()->status);

        $validation = AiValidation::query()->sole();
        $this->assertSame(AiVerdict::Fail, $validation->verdict);
        $this->assertSame([PhotoOrigin::REJECTION, 'Ada tulisan "AI GENERATED" di tengah foto.'], $validation->reasons);
    }

    #[TestWith(['ai_suspected'])]
    #[TestWith(['internet'])]
    public function test_a_doubtful_photo_never_passes_without_a_flag_for_the_admin(string $origin): void
    {
        $this->fakeAnswer(['photo_origin' => $origin, 'verdict' => 'pass', 'score' => 0.7, 'criticality' => 'medium', 'reasons' => ['Bayangan tiang tidak konsisten.']]);
        $report = $this->report();

        ReportSubmitted::dispatch($report);

        $this->assertSame(ReportStatus::AdminReview, $report->fresh()->status);
        $this->assertSame(AiVerdict::Flag, AiValidation::query()->sole()->verdict);
    }

    public function test_the_instruction_explains_how_to_recognise_ai_generated_photos(): void
    {
        $this->fakeAnswer(['verdict' => 'pass', 'score' => 0.9, 'criticality' => 'low', 'reasons' => []]);

        app(AiValidator::class)->validate($this->report());

        Http::assertSent(fn (Request $request): bool => str_contains((string) data_get($request->data(), 'system'), PhotoOrigin::INSTRUCTION));
    }

    /**
     * Builds an Anthropic SSE payload from a sequence of raw event objects.
     *
     * @param  list<array<string, mixed>>  $events
     */
    private function sseBody(array $events): string
    {
        return implode("\n\n", array_map(
            fn (array $event): string => 'event: '.$event['type']."\ndata: ".json_encode($event, JSON_UNESCAPED_UNICODE),
            $events,
        ))."\n\n";
    }

    public function test_streaming_sse_from_claude_broadcasts_live_progress_and_completion(): void
    {
        Event::fake([AiValidationUpdated::class]);

        $sse = $this->sseBody([
            ['type' => 'message_start', 'message' => ['id' => 'msg_stream']],
            ['type' => 'content_block_start', 'index' => 0, 'content_block' => ['type' => 'thinking', 'thinking' => '']],
            ['type' => 'content_block_delta', 'index' => 0, 'delta' => ['type' => 'thinking_delta', 'thinking' => 'Memeriksa foto...']],
            ['type' => 'content_block_stop', 'index' => 0],
            ['type' => 'content_block_start', 'index' => 1, 'content_block' => ['type' => 'text', 'text' => '']],
            ['type' => 'content_block_delta', 'index' => 1, 'delta' => ['type' => 'text_delta', 'text' => '{"photo_origin":"camera","verdict":"pass","score":0.94,"criticality":"high","reasons":["Foto menampilkan ']],
            ['type' => 'content_block_delta', 'index' => 1, 'delta' => ['type' => 'text_delta', 'text' => 'lubang besar di badan jalan.","Judul dan deskripsi sesuai dengan bukti foto."]}']],
            ['type' => 'content_block_stop', 'index' => 1],
            ['type' => 'message_delta', 'delta' => ['stop_reason' => 'end_turn']],
            ['type' => 'message_stop'],
        ]);

        Http::fake([
            'api.anthropic.com/*' => Http::response($sse, 200, ['Content-Type' => 'text/event-stream']),
        ]);

        $report = $this->report();

        ReportSubmitted::dispatch($report);

        $this->assertSame(ReportStatus::AdminReview, $report->fresh()->status);
        $this->assertSame(Criticality::High, $report->fresh()->criticality);

        Http::assertSent(fn (Request $request): bool => $request['stream'] === true
            && $request->hasHeader('Accept', 'text/event-stream'));

        $dispatched = Event::dispatched(AiValidationUpdated::class)->map(fn (array $call): AiValidationUpdated => $call[0]);
        $phases = $dispatched->pluck('phase')->all();

        $this->assertSame('started', $phases[0]);
        $this->assertContains('thinking', $phases);
        $this->assertContains('streaming', $phases);
        $this->assertSame('completed', $phases[array_key_last($phases)]);

        $completed = $dispatched->last();
        $this->assertSame('admin_review', $completed->status);
        $this->assertSame('pass', $completed->verdict);
        $this->assertSame('claude-haiku-5-5', $completed->model);
        $this->assertCount(2, $completed->reasons);
        $this->assertSame(
            ["private-reports.{$report->id}", "private-users.{$report->reporter_id}.reports"],
            array_map(fn ($ch): string => $ch->name, $completed->broadcastOn()),
        );
    }

    public function test_streaming_refusal_routes_report_to_admin_as_flag(): void
    {
        Event::fake([AiValidationUpdated::class]);

        $sse = $this->sseBody([
            ['type' => 'message_start', 'message' => ['id' => 'msg_refuse']],
            ['type' => 'message_delta', 'delta' => ['stop_reason' => 'refusal']],
            ['type' => 'message_stop'],
        ]);

        Http::fake([
            'api.anthropic.com/*' => Http::response($sse, 200, ['Content-Type' => 'text/event-stream']),
        ]);

        $report = $this->report();
        ReportSubmitted::dispatch($report);

        $this->assertSame(ReportStatus::AdminReview, $report->fresh()->status);
        $this->assertSame(AiVerdict::Flag, AiValidation::query()->sole()->verdict);

        Event::assertDispatched(AiValidationUpdated::class, fn (AiValidationUpdated $e): bool => $e->phase === 'completed' && $e->verdict === 'flag');
    }

    public function test_broadcasting_auth_allows_report_owner_and_admin_only(): void
    {
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'test-reverb-key',
            'broadcasting.connections.reverb.secret' => 'test-reverb-secret',
            'broadcasting.connections.reverb.app_id' => 'test-app-id',
        ]);
        Broadcast::purge();
        require base_path('routes/channels.php');

        $owner = User::factory()->create();
        $other = User::factory()->create();
        $admin = User::factory()->admin()->create();
        $report = Report::factory()->for($owner, 'reporter')->status(ReportStatus::AiValidation)->create();

        $this->postJson('/api/v1/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => "private-reports.{$report->id}",
        ])->assertUnauthorized();

        $this->actingAs($owner, 'api')->postJson('/api/v1/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => "private-reports.{$report->id}",
        ])->assertOk()->assertJsonStructure(['auth']);

        $this->actingAs($admin, 'api')->postJson('/api/v1/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => "private-reports.{$report->id}",
        ])->assertOk()->assertJsonStructure(['auth']);

        $this->actingAs($other, 'api')->postJson('/api/v1/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => "private-reports.{$report->id}",
        ])->assertForbidden();

        $this->actingAs($owner, 'api')->postJson('/api/v1/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => "private-users.{$owner->id}.reports",
        ])->assertOk()->assertJsonStructure(['auth']);

        $this->actingAs($other, 'api')->postJson('/api/v1/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => "private-users.{$owner->id}.reports",
        ])->assertForbidden();
    }

    public function test_auto_corrects_typos_and_tags_from_photo_context_and_broadcasts_updated_fields(): void
    {
        Event::fake([AiValidationUpdated::class]);

        Tag::query()->create(['name' => 'wonokromo']);
        $typoTag = Tag::query()->create(['name' => 'lmpumati']);
        $wrongCategory = Tag::query()->create(['name' => 'fasilitas_umum']);

        $report = Report::factory()->status(ReportStatus::AiValidation)->create([
            'title' => 'Lmpu jln mti dpn psr wnokromo',
            'description' => 'lmpu jln udh 2 mggu gk nyala2, gelap bgt klo malem',
        ]);
        $path = "reports/{$report->id}/foto-0.jpg";
        Storage::disk('public')->put($path, 'foto-0');
        ReportPhoto::create([
            'report_id' => $report->id,
            'path' => $path,
            'mime' => 'image/jpeg',
            'size' => 100,
            'sort_order' => 0,
        ]);
        $report->tags()->sync([$wrongCategory->id, $typoTag->id]);

        $this->fakeAnswer([
            'verdict' => 'pass',
            'score' => 0.93,
            'criticality' => 'medium',
            'reasons' => ['Foto menunjukkan lampu jalan padam pada malam hari dan sesuai dengan keterangan.'],
            'corrections' => [
                'has_changes' => true,
                'title' => 'Lampu jalan padam di depan Pasar Wonokromo',
                'description' => 'Lampu jalan sudah dua minggu tidak menyala sehingga area sangat gelap pada malam hari.',
                'tags' => ['penerangan_jalan', 'wonokromo'],
                'summary' => [
                    'Memperbaiki typo dan singkatan pada judul serta keterangan.',
                    'Menyesuaikan kategori tagar menjadi #penerangan_jalan dan #wonokromo sesuai foto.',
                ],
            ],
        ]);

        ReportSubmitted::dispatch($report);

        $report->refresh()->load('tags');
        $this->assertSame(ReportStatus::AdminReview, $report->status);
        $this->assertSame('Lampu jalan padam di depan Pasar Wonokromo', $report->title);
        $this->assertSame('Lampu jalan sudah dua minggu tidak menyala sehingga area sangat gelap pada malam hari.', $report->description);
        $this->assertEqualsCanonicalizing(['penerangan_jalan', 'wonokromo'], $report->tags->pluck('name')->values()->all());

        Http::assertSent(function (Request $request): bool {
            $content = $request['messages'][0]['content'];
            $text = $content[array_key_last($content)]['text'];
            $system = (string) data_get($request->data(), 'system');

            return str_contains($text, 'Tagar kategori resmi: jalan_rusak, trotoar, penerangan_jalan')
                && str_contains($text, 'wonokromo')
                && str_contains($system, 'dilarang mengarang fakta baru');
        });

        Event::assertDispatched(AiValidationUpdated::class, function (AiValidationUpdated $event) use ($report): bool {
            $eventTags = $event->tags ?? [];
            sort($eventTags);

            return $event->phase === 'completed'
                && $event->reportId === $report->id
                && $event->autoCorrected === true
                && $event->title === 'Lampu jalan padam di depan Pasar Wonokromo'
                && $eventTags === ['penerangan_jalan', 'wonokromo']
                && count($event->correctionSummary) === 2;
        });
    }

    public function test_does_not_overwrite_report_when_verdict_is_fail_or_no_changes_needed(): void
    {
        Event::fake([AiValidationUpdated::class]);

        $reportFail = $this->report();
        $originalTitle = $reportFail->title;
        $originalDescription = $reportFail->description;

        $this->fakeAnswer([
            'verdict' => 'fail',
            'score' => 0.91,
            'criticality' => 'low',
            'reasons' => ['Foto tidak menunjukkan kerusakan fasilitas umum.'],
            'corrections' => [
                'has_changes' => true,
                'title' => 'Judul tidak boleh diterapkan saat fail',
                'description' => 'Deskripsi tidak boleh diterapkan saat fail',
                'tags' => ['jalan_rusak'],
                'summary' => ['Tidak boleh diterapkan'],
            ],
        ]);

        ReportSubmitted::dispatch($reportFail);

        $reportFail->refresh();
        $this->assertSame(ReportStatus::Rejected, $reportFail->status);
        $this->assertSame($originalTitle, $reportFail->title);
        $this->assertSame($originalDescription, $reportFail->description);

        Event::assertDispatched(AiValidationUpdated::class, fn (AiValidationUpdated $e): bool => $e->phase === 'completed'
            && $e->reportId === $reportFail->id
            && $e->autoCorrected === false);
    }
}
