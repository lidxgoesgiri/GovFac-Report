<?php

namespace App\Modules\Government\Tests\Feature;

use App\Modules\Auth\Models\User;
use App\Modules\Report\Models\Report;
use App\Modules\Shared\Enums\ReportStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class GovReportDashboardTest extends TestCase
{
    use RefreshDatabase;

    private User $government;

    protected function setUp(): void
    {
        parent::setUp();

        $this->government = User::factory()->government()->create();
    }

    public function test_the_list_only_holds_forwarded_approved_and_scheduled_reports_newest_change_first(): void
    {
        foreach (ReportStatus::cases() as $status) {
            Report::factory()->status($status)->create();
        }

        Carbon::setTestNow(now()->addMinute());
        $latest = Report::factory()->status(ReportStatus::Forwarded)->create();

        $response = $this->actingAs($this->government, 'api')
            ->getJson('/api/v1/gov/reports')
            ->assertOk()
            ->assertJsonPath('meta.total', 4)
            ->assertJsonPath('data.0.id', $latest->id)
            ->assertJsonMissingPath('data.0.description');

        $this->assertEqualsCanonicalizing(
            ['forwarded', 'forwarded', 'gov_approved', 'scheduled'],
            array_column($response->json('data'), 'status'),
        );
    }

    public function test_the_list_filters_by_one_visible_status(): void
    {
        Report::factory()->status(ReportStatus::Forwarded)->create();
        $scheduled = Report::factory()->status(ReportStatus::Scheduled)->create();

        $this->actingAs($this->government, 'api')
            ->getJson('/api/v1/gov/reports?status=scheduled')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $scheduled->id);
    }

    public function test_filtering_by_a_status_the_government_cannot_see_is_rejected(): void
    {
        $this->actingAs($this->government, 'api')
            ->getJson('/api/v1/gov/reports?status=approved')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');
    }

    public function test_the_detail_of_a_visible_report_is_complete(): void
    {
        $report = Report::factory()->status(ReportStatus::GovApproved)->create(['description' => 'Tiga lampu mati.']);

        $this->actingAs($this->government, 'api')
            ->getJson("/api/v1/gov/reports/{$report->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $report->id)
            ->assertJsonPath('data.description', 'Tiga lampu mati.')
            ->assertJsonPath('data.reporter.id', $report->reporter_id);
    }

    public function test_reports_before_forwarding_are_not_found_even_by_id(): void
    {
        foreach ([ReportStatus::AiValidation, ReportStatus::AdminReview, ReportStatus::Approved, ReportStatus::Rejected, ReportStatus::Cancelled] as $status) {
            $report = Report::factory()->status($status)->create();

            $this->actingAs($this->government, 'api')
                ->getJson("/api/v1/gov/reports/{$report->id}")
                ->assertNotFound();
        }

        $this->actingAs($this->government, 'api')->getJson('/api/v1/gov/reports/999999')->assertNotFound();
    }

    public function test_only_government_accounts_may_open_the_dashboard(): void
    {
        $this->getJson('/api/v1/gov/reports')->assertUnauthorized();
        $this->actingAs(User::factory()->create(), 'api')->getJson('/api/v1/gov/reports')->assertForbidden();
        $this->actingAs(User::factory()->admin()->create(), 'api')->getJson('/api/v1/gov/reports')->assertForbidden();
    }
}
