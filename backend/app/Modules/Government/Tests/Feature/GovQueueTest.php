<?php

namespace App\Modules\Government\Tests\Feature;

use App\Modules\Auth\Models\User;
use App\Modules\Report\Models\Report;
use App\Modules\Report\Models\ReportStatusHistory;
use App\Modules\Shared\Enums\Criticality;
use App\Modules\Shared\Enums\ReportStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class GovQueueTest extends TestCase
{
    use RefreshDatabase;

    private User $government;

    protected function setUp(): void
    {
        parent::setUp();

        $this->government = User::factory()->government()->create();
    }

    private function forwarded(?Criticality $criticality, int $likes, string $forwardedAt): Report
    {
        $report = Report::factory()->status(ReportStatus::Forwarded)->create(['criticality' => $criticality]);
        $report->forceFill(['likes_count' => $likes])->save();

        Carbon::setTestNow($forwardedAt);
        ReportStatusHistory::query()->create([
            'report_id' => $report->id,
            'from_status' => ReportStatus::Approved,
            'to_status' => ReportStatus::Forwarded,
        ]);
        Carbon::setTestNow();

        return $report;
    }

    public function test_the_queue_orders_by_criticality_then_likes_then_waiting_time(): void
    {
        $unknown = $this->forwarded(null, 99, '2026-11-01 08:00:00');
        $low = $this->forwarded(Criticality::Low, 50, '2026-11-01 08:00:00');
        $mediumPopular = $this->forwarded(Criticality::Medium, 30, '2026-11-03 08:00:00');
        $highWaitingLonger = $this->forwarded(Criticality::High, 1, '2026-11-01 08:00:00');
        $highWaitingShorter = $this->forwarded(Criticality::High, 1, '2026-11-02 08:00:00');
        $mediumQuiet = $this->forwarded(Criticality::Medium, 2, '2026-11-01 08:00:00');

        $response = $this->actingAs($this->government, 'api')
            ->getJson('/api/v1/gov/reports/queue')
            ->assertOk()
            ->assertJsonPath('meta.total', 6)
            ->assertJsonPath('data.0.forwarded_at', '2026-11-01T08:00:00.000000Z')
            ->assertJsonPath('data.0.pdf_url', route('reports.pdf', ['id' => $highWaitingLonger->id]));

        $this->assertSame(
            [$highWaitingLonger->id, $highWaitingShorter->id, $mediumPopular->id, $mediumQuiet->id, $low->id, $unknown->id],
            array_column($response->json('data'), 'id'),
        );
    }

    public function test_only_reports_waiting_for_approval_are_queued(): void
    {
        foreach (ReportStatus::cases() as $status) {
            Report::factory()->status($status)->create();
        }

        $this->actingAs($this->government, 'api')
            ->getJson('/api/v1/gov/reports/queue')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.status', 'forwarded');
    }

    public function test_the_government_can_download_the_pdf_of_a_queued_report(): void
    {
        $report = $this->forwarded(Criticality::High, 0, '2026-11-01 08:00:00');

        $this->actingAs($this->government, 'api')
            ->get("/api/v1/reports/{$report->id}/pdf")
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_only_government_accounts_may_open_the_queue(): void
    {
        $this->getJson('/api/v1/gov/reports/queue')->assertUnauthorized();
        $this->actingAs(User::factory()->create(), 'api')->getJson('/api/v1/gov/reports/queue')->assertForbidden();
        $this->actingAs(User::factory()->admin()->create(), 'api')->getJson('/api/v1/gov/reports/queue')->assertForbidden();
    }
}
