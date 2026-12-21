<?php

namespace App\Modules\AiValidation\Tests\Feature;

use App\Modules\AiValidation\Jobs\ValidateReport;
use App\Modules\AiValidation\Models\AiValidation;
use App\Modules\Auth\Models\User;
use App\Modules\Report\Contracts\ReportContentReviser;
use App\Modules\Report\Contracts\ReportStatusService;
use App\Modules\Report\Events\ReportSubmitted;
use App\Modules\Report\Models\Report;
use App\Modules\Report\Models\ReportStatusHistory;
use App\Modules\Shared\Enums\ReasonCategory;
use App\Modules\Shared\Enums\ReportStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DuplicateReportTest extends TestCase
{
    use RefreshDatabase;

    private User $reporter;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.anthropic.key' => null,
            'services.gemini.key' => null,
            'filesystems.default' => 'public',
        ]);
        Storage::fake('public');

        $this->reporter = User::factory()->create();
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function submit(array $overrides = [], ?User $reporter = null): Report
    {
        $photo = UploadedFile::fake()->createWithContent('foto.png', base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII='
        ));

        $id = $this->actingAs($reporter ?? $this->reporter, 'api')
            ->post('/api/v1/reports', array_merge([
                'title' => 'Lampu jalan mati',
                'description' => 'Tiga lampu di depan taman mati sejak dua minggu.',
                'latitude' => -7.257472,
                'longitude' => 112.752088,
                'photos' => [$photo],
                'tags' => ['penerangan'],
            ], $overrides), ['Accept' => 'application/json'])
            ->assertCreated()
            ->json('data.id');

        return Report::query()->findOrFail($id);
    }

    public function test_the_same_report_sent_twice_is_rejected_as_a_duplicate(): void
    {
        $first = $this->submit();
        $second = $this->submit(['title' => '  LAMPU jalan   mati ', 'latitude' => -7.257600]);

        $this->assertSame(ReportStatus::AdminReview, $first->status);
        $this->assertSame(ReportStatus::Rejected, $second->status);

        $history = ReportStatusHistory::query()->where('report_id', $second->id)->latest('id')->firstOrFail();
        $this->assertSame(ReasonCategory::Duplicate, $history->reason_category);
        $this->assertStringContainsString($first->code, $history->note);
        $this->assertSame('fail', AiValidation::query()->where('report_id', $second->id)->sole()->verdict->value);
    }

    public function test_a_duplicate_is_found_even_after_the_ai_tidied_up_the_first_report(): void
    {
        $first = $this->submit();
        app(ReportContentReviser::class)->reviseContent($first, 'Lampu penerangan jalan padam', 'Tiga lampu padam.');

        $this->assertSame(ReportStatus::Rejected, $this->submit()->status);
    }

    public function test_another_spot_another_text_or_another_reporter_is_not_a_duplicate(): void
    {
        $this->submit();

        $this->assertSame(ReportStatus::AdminReview, $this->submit(['latitude' => -7.300000])->status);
        $this->assertSame(ReportStatus::AdminReview, $this->submit(['title' => 'Trotoar rusak'])->status);
        $this->assertSame(ReportStatus::AdminReview, $this->submit(reporter: User::factory()->create())->status);
    }

    public function test_a_finished_report_does_not_block_a_new_one(): void
    {
        $first = $this->submit();
        app(ReportStatusService::class)->transition($first, ReportStatus::Cancelled, $this->reporter);

        $this->assertSame(ReportStatus::AdminReview, $this->submit()->status);
    }

    public function test_a_double_submit_rejects_only_the_later_report(): void
    {
        Event::fake([ReportSubmitted::class]);
        $first = $this->submit();
        $second = $this->submit();

        // Both are still waiting, and the queue happens to pick up the later one first.
        ValidateReport::dispatchSync($second, 1);
        ValidateReport::dispatchSync($first, 1);

        $this->assertSame(ReportStatus::AdminReview, $first->refresh()->status);
        $this->assertSame(ReportStatus::Rejected, $second->refresh()->status);
    }

    public function test_a_duplicate_can_be_changed_and_sent_again(): void
    {
        $this->submit();
        $second = $this->submit();

        $this->actingAs($this->reporter, 'api')
            ->putJson("/api/v1/reports/{$second->id}", [
                'title' => 'Lampu jalan mati',
                'description' => 'Dua lampu lain di sisi timur taman juga mati.',
                'tags' => ['penerangan'],
            ])
            ->assertOk();

        $this->assertSame(ReportStatus::AdminReview, $second->refresh()->status);
    }
}
