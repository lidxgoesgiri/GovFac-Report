<?php

namespace App\Modules\AiValidation\Tests\Feature;

use App\Modules\AiValidation\Contracts\AiValidator;
use App\Modules\AiValidation\Contracts\AiVerdict;
use App\Modules\AiValidation\Models\AiValidation;
use App\Modules\AiValidation\Services\GeminiAiValidator;
use App\Modules\AiValidation\Services\RuleBasedAiValidator;
use App\Modules\AiValidation\Support\PhotoOrigin;
use App\Modules\Report\Events\ReportSubmitted;
use App\Modules\Report\Models\Report;
use App\Modules\Report\Models\ReportPhoto;
use App\Modules\Shared\Enums\Criticality;
use App\Modules\Shared\Enums\ReportStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Tests\TestCase;

class GeminiAiValidatorTest extends TestCase
{
    use RefreshDatabase;

    private const ENDPOINT = 'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.ai_validation.driver' => 'gemini',
            'services.gemini.key' => 'test-key',
            'services.gemini.model' => 'gemini-2.5-flash',
            'filesystems.default' => 'public',
        ]);
        Storage::fake('public');
        // Nothing may reach the real Gemini API from a test.
        Http::preventStrayRequests();
    }

    /**
     * @param  array<string, mixed>|string  $answer  the JSON Gemini writes, or raw text
     */
    private function fakeAnswer(array|string $answer): void
    {
        $text = is_string($answer) ? $answer : json_encode(['photo_origin' => 'camera', ...$answer]);

        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [['content' => ['parts' => [['text' => $text]]], 'finishReason' => 'STOP']],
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
            ReportPhoto::create(['report_id' => $report->id, 'path' => $path, 'mime' => 'image/jpeg', 'size' => $size, 'sort_order' => $order]);
        }

        return $report;
    }

    public function test_gemini_is_used_only_when_a_key_is_set(): void
    {
        $this->assertInstanceOf(GeminiAiValidator::class, app(AiValidator::class));

        config(['services.gemini.key' => null]);

        $this->assertInstanceOf(RuleBasedAiValidator::class, app(AiValidator::class));
    }

    public function test_photos_and_text_go_to_gemini_with_the_response_schema(): void
    {
        $this->fakeAnswer(['verdict' => 'pass', 'score' => 0.92, 'criticality' => 'high', 'reasons' => []]);

        $result = app(AiValidator::class)->validate($this->report([100, 100]));

        $this->assertSame(AiVerdict::Pass, $result->verdict);
        $this->assertSame(Criticality::High, $result->criticality);
        $this->assertSame(0.92, $result->score);
        $this->assertSame('gemini-2.5-flash', $result->model);

        Http::assertSent(function (Request $request): bool {
            $parts = $request['contents'][0]['parts'];

            // The key travels in a header only, never in the URL where logs could pick it up.
            return $request->url() === self::ENDPOINT
                && $request->hasHeader('x-goog-api-key', 'test-key')
                && $parts[0]['inline_data'] === ['mime_type' => 'image/jpeg', 'data' => base64_encode('foto-0')]
                && $parts[1]['inline_data']['data'] === base64_encode('foto-1')
                && str_contains($parts[2]['text'], 'Jalan berlubang di depan pasar')
                && $request['generationConfig']['responseSchema'] === GeminiAiValidator::schema()
                && $request['generationConfig']['thinkingConfig'] === ['thinkingBudget' => 0];
        });
    }

    public function test_thinking_stays_on_for_models_that_cannot_turn_it_off(): void
    {
        config(['services.gemini.model' => 'gemini-2.5-pro']);
        $this->fakeAnswer(['verdict' => 'pass', 'score' => 0.8, 'criticality' => 'medium', 'reasons' => []]);

        app(AiValidator::class)->validate($this->report());

        Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/gemini-2.5-pro:generateContent')
            && ! isset($request['generationConfig']['thinkingConfig']));
    }

    public function test_photos_past_the_inline_size_budget_are_left_out_and_mentioned(): void
    {
        $this->fakeAnswer(['verdict' => 'pass', 'score' => 0.8, 'criticality' => 'medium', 'reasons' => []]);
        $sixMegabytes = 6 * 1024 * 1024;

        app(AiValidator::class)->validate($this->report([$sixMegabytes, $sixMegabytes, $sixMegabytes]));

        Http::assertSent(function (Request $request): bool {
            $parts = $request['contents'][0]['parts'];

            return count($parts) === 3 && str_contains($parts[2]['text'], '1 foto lain tidak disertakan');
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

    public function test_a_report_held_back_by_the_safety_filter_goes_to_the_admin_as_flag(): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['promptFeedback' => ['blockReason' => 'SAFETY']])]);

        $result = app(AiValidator::class)->validate($this->report());

        $this->assertSame(AiVerdict::Flag, $result->verdict);
        $this->assertNotSame([], $result->reasons);
    }

    public function test_a_failing_verdict_rejects_the_report_with_the_reasons_from_gemini(): void
    {
        $this->fakeAnswer(['verdict' => 'fail', 'score' => 0.88, 'criticality' => 'low', 'reasons' => ['Foto tidak menunjukkan fasilitas umum.']]);
        $report = $this->report();

        ReportSubmitted::dispatch($report);

        $this->assertSame(ReportStatus::Rejected, $report->fresh()->status);

        $validation = AiValidation::query()->sole();
        $this->assertSame('fail', $validation->verdict->value);
        $this->assertSame(0.88, $validation->score);
        $this->assertSame(['Foto tidak menunjukkan fasilitas umum.'], $validation->reasons);
        $this->assertSame('gemini-2.5-flash', $validation->model);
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

        Http::assertSent(fn (Request $request): bool => str_contains((string) data_get($request->data(), 'systemInstruction.parts.0.text'), PhotoOrigin::INSTRUCTION));
    }
}
