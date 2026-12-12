<?php

namespace App\Modules\Government\Tests\Feature;

use App\Modules\Auth\Models\User;
use App\Modules\Government\Models\GovApproval;
use App\Modules\Report\Events\ReportStatusChanged;
use App\Modules\Report\Models\Report;
use App\Modules\Report\Models\ReportStatusHistory;
use App\Modules\Report\Services\ReportPdfService;
use App\Modules\Shared\Enums\ReportStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class GovApprovalTest extends TestCase
{
    use RefreshDatabase;

    private User $government;

    private Report $report;

    protected function setUp(): void
    {
        parent::setUp();
        config(['filesystems.default' => 'local']);
        Storage::fake('local');

        $this->government = User::factory()->government()->create();
        $this->report = Report::factory()->status(ReportStatus::Forwarded)->create();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'signature' => UploadedFile::fake()->image('ttd.png', 300, 120),
            'signer_name' => 'Ir. Siti Rahma',
            'signer_title' => 'Kepala Dinas Pekerjaan Umum',
        ], $overrides);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function approve(Report $report, array $overrides = []): TestResponse
    {
        return $this->actingAs($this->government, 'api')
            ->post("/api/v1/gov/reports/{$report->id}/approve", $this->payload($overrides), ['Accept' => 'application/json']);
    }

    public function test_the_government_approves_with_a_signature_and_the_signed_pdf_is_hashed(): void
    {
        $this->approve($this->report)
            ->assertOk()
            ->assertJsonPath('data.status', 'gov_approved')
            ->assertJsonPath('data.gov_approval.signer_name', 'Ir. Siti Rahma')
            ->assertJsonPath('data.gov_approval.signer_title', 'Kepala Dinas Pekerjaan Umum');

        $history = ReportStatusHistory::query()->where('report_id', $this->report->id)->sole();
        $this->assertSame(ReportStatus::Forwarded, $history->from_status);
        $this->assertSame(ReportStatus::GovApproved, $history->to_status);
        $this->assertSame($this->government->id, $history->actor_id);

        $approval = GovApproval::query()->sole();
        $this->assertSame($this->report->id, $approval->report_id);
        $this->assertSame($this->government->id, $approval->signer_id);
        Storage::disk('local')->assertExists($approval->signature_path);
        Storage::disk('local')->assertExists($approval->document_path);
        $this->assertSame(hash('sha256', Storage::disk('local')->get($approval->document_path)), $approval->document_hash);
        $this->assertStringStartsWith('%PDF', Storage::disk('local')->get($approval->document_path));
    }

    public function test_the_pdf_download_is_the_stored_signed_copy(): void
    {
        $this->approve($this->report)->assertOk();
        // A copy rendered now carries another print date, so its hash would not match.
        $this->travel(5)->minutes();

        $pdf = $this->actingAs($this->government, 'api')
            ->get("/api/v1/reports/{$this->report->id}/pdf")
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');

        $this->assertSame(GovApproval::query()->sole()->document_hash, hash('sha256', $pdf->getContent()));
    }

    public function test_a_missing_signed_pdf_is_an_error_rather_than_a_new_copy(): void
    {
        $this->approve($this->report)->assertOk();
        Storage::disk('local')->delete(GovApproval::query()->sole()->document_path);

        $this->actingAs($this->government, 'api')
            ->getJson("/api/v1/reports/{$this->report->id}/pdf")
            ->assertServerError();
    }

    public function test_a_failure_after_the_commit_keeps_the_files_of_the_approval(): void
    {
        // ReportStatusChanged is dispatched after the commit, where a queued listener may fail to reach Redis.
        Event::listen(ReportStatusChanged::class, fn (): never => throw new RuntimeException('Redis tidak tersedia.'));

        $this->approve($this->report)->assertServerError();

        $approval = GovApproval::query()->sole();
        Storage::disk('local')->assertExists([$approval->signature_path, $approval->document_path]);
    }

    public function test_a_pdf_that_cannot_be_stored_rolls_the_approval_back(): void
    {
        $uuid = Str::freezeUuids();
        // A directory in its place makes put() fail; it returns false because no disk is set to throw.
        Storage::disk('local')->makeDirectory("gov-approvals/{$this->report->id}/{$uuid}.pdf");

        $this->approve($this->report)->assertServerError();

        $this->assertSame(ReportStatus::Forwarded, $this->report->fresh()->status);
        $this->assertSame(0, GovApproval::query()->count());
        $this->assertSame(0, ReportStatusHistory::query()->count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_the_report_pdf_carries_the_approval_block_after_signing(): void
    {
        $this->approve($this->report)->assertOk();

        $html = app(ReportPdfService::class)->html($this->report->fresh(['photos', 'tags', 'reporter']));

        $this->assertStringContainsString('Pengesahan pemerintah', $html);
        $this->assertStringContainsString('Ir. Siti Rahma', $html);
        $this->assertStringContainsString('data:image/png;base64,', $html);
    }

    public function test_the_pdf_has_no_approval_block_before_signing(): void
    {
        $html = app(ReportPdfService::class)->html($this->report->fresh(['photos', 'tags', 'reporter']));

        $this->assertStringNotContainsString('Pengesahan pemerintah', $html);
    }

    public function test_an_approval_cannot_be_given_twice_or_revoked(): void
    {
        $this->approve($this->report)->assertOk();

        $this->approve($this->report)
            ->assertConflict()
            ->assertJsonPath('current_status', 'gov_approved');

        $this->assertSame(1, GovApproval::query()->count());
        $this->assertCount(2, Storage::disk('local')->allFiles());

        $this->expectException(LogicException::class);
        GovApproval::query()->sole()->delete();
    }

    /**
     * @return array<string, array{ReportStatus}>
     */
    public static function visibleButNotForwarded(): array
    {
        return [
            'gov_approved' => [ReportStatus::GovApproved],
            'scheduled' => [ReportStatus::Scheduled],
        ];
    }

    #[DataProvider('visibleButNotForwarded')]
    public function test_reports_past_approval_answer_409(ReportStatus $status): void
    {
        $report = Report::factory()->status($status)->create();

        $this->approve($report)->assertConflict();

        $this->assertSame(0, GovApproval::query()->count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_reports_not_yet_forwarded_are_not_found(): void
    {
        $report = Report::factory()->status(ReportStatus::Approved)->create();

        $this->approve($report)->assertNotFound();
        $this->actingAs($this->government, 'api')
            ->post('/api/v1/gov/reports/999999/approve', $this->payload(), ['Accept' => 'application/json'])
            ->assertNotFound();

        $this->assertSame(ReportStatus::Approved, $report->fresh()->status);
    }

    public function test_the_signature_must_be_a_png_and_the_signer_must_be_named(): void
    {
        $this->approve($this->report, ['signature' => UploadedFile::fake()->image('ttd.jpg')])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('signature');

        $this->approve($this->report, ['signature' => UploadedFile::fake()->create('ttd.png', 10, 'text/plain')])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('signature');

        $this->approve($this->report, ['signer_name' => '', 'signer_title' => ''])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['signer_name', 'signer_title']);

        $this->assertSame(ReportStatus::Forwarded, $this->report->fresh()->status);
    }

    public function test_only_government_accounts_may_approve(): void
    {
        $url = "/api/v1/gov/reports/{$this->report->id}/approve";

        $this->postJson($url)->assertUnauthorized();
        $this->actingAs(User::factory()->create(), 'api')->postJson($url)->assertForbidden();
        $this->actingAs(User::factory()->admin()->create(), 'api')->postJson($url)->assertForbidden();
    }

    public function test_the_detail_shows_the_approval(): void
    {
        $this->approve($this->report)->assertOk();

        $this->actingAs($this->government, 'api')
            ->getJson("/api/v1/gov/reports/{$this->report->id}")
            ->assertOk()
            ->assertJsonPath('data.gov_approval.signer_name', 'Ir. Siti Rahma')
            ->assertJsonPath('data.gov_approval.document_hash', GovApproval::query()->sole()->document_hash);
    }
}
