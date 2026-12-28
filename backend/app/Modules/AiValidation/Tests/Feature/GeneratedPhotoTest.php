<?php

namespace App\Modules\AiValidation\Tests\Feature;

use App\Modules\AiValidation\Contracts\AiVerdict;
use App\Modules\AiValidation\Models\AiValidation;
use App\Modules\AiValidation\Support\PhotoOrigin;
use App\Modules\Report\Events\ReportSubmitted;
use App\Modules\Report\Models\Report;
use App\Modules\Report\Models\ReportPhoto;
use App\Modules\Shared\Enums\ReportStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class GeneratedPhotoTest extends TestCase
{
    use RefreshDatabase;

    private const GENERATED = '<x:xmpmeta DigitalSourceType="http://cv.iptc.org/newscodes/digitalsourcetype/trainedAlgorithmicMedia"/>';

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.ai_validation.driver' => 'rule_based', 'filesystems.default' => 'public']);
        Storage::fake('public');
        Http::preventStrayRequests();
    }

    /**
     * @param  list<string>  $photos  the contents of each stored photo
     */
    private function submit(array $photos): Report
    {
        $report = Report::factory()->create([
            'title' => 'Jalan berlubang di depan pasar',
            'description' => 'Lubang selebar setengah lajur, sering tergenang saat hujan.',
        ]);

        foreach ($photos as $order => $bytes) {
            $path = "reports/{$report->id}/foto-{$order}.jpg";
            Storage::disk('public')->put($path, $bytes);
            ReportPhoto::create(['report_id' => $report->id, 'path' => $path, 'mime' => 'image/jpeg', 'size' => strlen($bytes), 'sort_order' => $order]);
        }

        ReportSubmitted::dispatch($report);

        return $report->fresh();
    }

    public function test_a_photo_marked_as_ai_generated_is_rejected_whatever_the_provider(): void
    {
        $report = $this->submit(['foto biasa', 'foto '.self::GENERATED]);

        $this->assertSame(ReportStatus::Rejected, $report->status);

        $validation = AiValidation::query()->sole();
        $this->assertSame(AiVerdict::Fail, $validation->verdict);
        $this->assertSame(PhotoOrigin::REJECTION, $validation->reasons[0]);
    }

    public function test_the_marked_photo_is_not_sent_to_claude(): void
    {
        config(['services.ai_validation.driver' => 'claude', 'services.anthropic.key' => 'test-key']);
        Http::fake();

        $this->submit(['foto '.self::GENERATED]);

        Http::assertNothingSent();
    }

    public function test_ordinary_photos_continue_to_the_validator(): void
    {
        $this->assertSame(ReportStatus::AdminReview, $this->submit(['foto biasa'])->status);
    }
}
