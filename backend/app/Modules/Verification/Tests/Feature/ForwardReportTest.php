<?php

namespace App\Modules\Verification\Tests\Feature;

use App\Modules\Auth\Models\User;
use App\Modules\Report\Models\Report;
use App\Modules\Report\Models\ReportStatusHistory;
use App\Modules\Shared\Enums\ReportStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ForwardReportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Report $report;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->report = Report::factory()->status(ReportStatus::Approved)->create();
    }

    public function test_admin_forwards_an_approved_report_and_every_government_account_is_notified(): void
    {
        $governments = User::factory()->government()->count(2)->create();

        $this->actingAs($this->admin, 'api')
            ->postJson("/api/v1/admin/reports/{$this->report->id}/forward")
            ->assertOk()
            ->assertJsonPath('data.id', $this->report->id)
            ->assertJsonPath('data.status', 'forwarded');

        $history = ReportStatusHistory::query()->where('report_id', $this->report->id)->sole();
        $this->assertSame(ReportStatus::Approved, $history->from_status);
        $this->assertSame(ReportStatus::Forwarded, $history->to_status);
        $this->assertSame($this->admin->id, $history->actor_id);

        foreach ($governments as $government) {
            /** @var DatabaseNotification $notification */
            $notification = $government->notifications()->sole();
            $this->assertSame('report_forwarded', $notification->type);
            $this->assertSame($this->report->id, $notification->data['report_id']);
        }

        $this->assertSame(0, $this->admin->notifications()->count());
        $this->assertSame(0, $this->report->reporter->notifications()->count());
    }

    public function test_admin_can_export_the_pdf_before_forwarding(): void
    {
        $this->actingAs($this->admin, 'api')
            ->get("/api/v1/reports/{$this->report->id}/pdf")
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_forwarding_twice_is_rejected_with_409(): void
    {
        $this->actingAs($this->admin, 'api')->postJson("/api/v1/admin/reports/{$this->report->id}/forward")->assertOk();

        $this->actingAs($this->admin, 'api')
            ->postJson("/api/v1/admin/reports/{$this->report->id}/forward")
            ->assertConflict()
            ->assertJsonPath('code', 'invalid_status_transition')
            ->assertJsonPath('current_status', 'forwarded');

        $this->assertSame(1, ReportStatusHistory::query()->count());
    }

    /**
     * @return array<string, array{ReportStatus}>
     */
    public static function notApprovedStatuses(): array
    {
        return collect(ReportStatus::cases())
            ->reject(fn (ReportStatus $status): bool => $status === ReportStatus::Approved)
            ->mapWithKeys(fn (ReportStatus $status): array => [$status->value => [$status]])
            ->all();
    }

    #[DataProvider('notApprovedStatuses')]
    public function test_only_approved_reports_can_be_forwarded(ReportStatus $status): void
    {
        $report = Report::factory()->status($status)->create();

        $this->actingAs($this->admin, 'api')
            ->postJson("/api/v1/admin/reports/{$report->id}/forward")
            ->assertConflict()
            ->assertJsonPath('current_status', $status->value);

        $this->assertSame($status, $report->fresh()->status);
    }

    public function test_guests_other_roles_and_missing_reports_are_refused(): void
    {
        $url = "/api/v1/admin/reports/{$this->report->id}/forward";

        $this->postJson($url)->assertUnauthorized();
        $this->actingAs(User::factory()->create(), 'api')->postJson($url)->assertForbidden();
        $this->actingAs(User::factory()->government()->create(), 'api')->postJson($url)->assertForbidden();
        $this->actingAs($this->admin, 'api')->postJson('/api/v1/admin/reports/999999/forward')->assertNotFound();

        $this->assertSame(ReportStatus::Approved, $this->report->fresh()->status);
    }
}
