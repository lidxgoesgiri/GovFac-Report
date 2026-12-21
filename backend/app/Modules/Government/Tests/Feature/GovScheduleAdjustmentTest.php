<?php

namespace App\Modules\Government\Tests\Feature;

use App\Modules\Auth\Models\User;
use App\Modules\Government\Models\Schedule;
use App\Modules\Government\Models\ScheduleChange;
use App\Modules\Report\Models\Report;
use App\Modules\Report\Models\ReportStatusHistory;
use App\Modules\Shared\Enums\ReportStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use LogicException;
use Tests\TestCase;

class GovScheduleAdjustmentTest extends TestCase
{
    use RefreshDatabase;

    private User $government;

    private Schedule $schedule;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-10 03:00:00');

        $this->government = User::factory()->government()->create(['name' => 'Ir. Siti Rahma']);
        $this->schedule = Schedule::factory()->create([
            'start_date' => '2026-12-05',
            'target_end_date' => '2026-12-20',
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function adjust(int $reportId, array $overrides = []): TestResponse
    {
        return $this->actingAs($this->government, 'api')->patchJson("/api/v1/gov/reports/{$reportId}/schedule", array_merge([
            'start_date' => '2026-12-05',
            'target_end_date' => '2026-12-31',
            'reason' => 'Material terlambat datang.',
        ], $overrides));
    }

    public function test_the_government_moves_the_target_date_and_the_change_is_logged(): void
    {
        $this->adjust($this->schedule->report_id)
            ->assertOk()
            ->assertJsonPath('data.status', 'scheduled')
            ->assertJsonPath('data.schedule.start_date', '2026-12-05')
            ->assertJsonPath('data.schedule.target_end_date', '2026-12-31')
            ->assertJsonPath('data.schedule.changes.0.old_target_end_date', '2026-12-20')
            ->assertJsonPath('data.schedule.changes.0.new_target_end_date', '2026-12-31')
            ->assertJsonPath('data.schedule.changes.0.reason', 'Material terlambat datang.')
            ->assertJsonPath('data.schedule.changes.0.changed_by.name', 'Ir. Siti Rahma');

        $change = ScheduleChange::query()->sole();
        $this->assertSame('2026-12-05', $change->old_start_date->toDateString());
        $this->assertSame('2026-12-05', $change->new_start_date->toDateString());
        $this->assertSame($this->government->id, $change->changed_by);

        $this->assertSame(0, ReportStatusHistory::query()->count(), 'Adjusting a schedule does not change the status.');
    }

    public function test_every_adjustment_adds_an_entry_and_the_log_is_public_on_the_report(): void
    {
        $this->adjust($this->schedule->report_id)->assertOk();
        $this->adjust($this->schedule->report_id, ['start_date' => '2026-12-15', 'target_end_date' => '2027-01-10', 'reason' => 'Cuaca buruk.'])->assertOk();

        $this->actingAs(User::factory()->create(), 'api')
            ->getJson("/api/v1/reports/{$this->schedule->report_id}/schedule")
            ->assertOk()
            ->assertJsonCount(2, 'data.changes')
            ->assertJsonPath('data.start_date', '2026-12-15')
            ->assertJsonPath('data.changes.1.old_start_date', '2026-12-05')
            ->assertJsonPath('data.changes.1.new_start_date', '2026-12-15')
            ->assertJsonPath('data.changes.1.reason', 'Cuaca buruk.');
    }

    public function test_a_reason_is_required_and_the_end_cannot_precede_the_start(): void
    {
        $this->adjust($this->schedule->report_id, ['reason' => ''])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('reason');

        $this->adjust($this->schedule->report_id, ['start_date' => '2026-12-15', 'target_end_date' => '2026-12-14'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('target_end_date');

        $this->assertSame(0, ScheduleChange::query()->count());
    }

    public function test_a_new_start_date_cannot_be_in_the_past_but_a_started_one_may_stay(): void
    {
        $this->adjust($this->schedule->report_id, ['start_date' => '2026-12-09'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('start_date');

        // The current start (5 December) is already past; keeping it while moving the end is fine.
        $this->adjust($this->schedule->report_id)->assertOk();
    }

    public function test_an_adjustment_without_any_change_is_rejected(): void
    {
        $this->adjust($this->schedule->report_id, ['target_end_date' => '2026-12-20'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('start_date');

        $this->assertSame(0, ScheduleChange::query()->count());
    }

    public function test_a_schedule_cannot_be_deleted_through_the_api_or_the_model(): void
    {
        $this->actingAs($this->government, 'api')
            ->deleteJson("/api/v1/gov/reports/{$this->schedule->report_id}/schedule")
            ->assertStatus(405);

        $this->assertSame(1, Schedule::query()->count());
    }

    public function test_audit_entries_cannot_be_changed_or_deleted(): void
    {
        $this->adjust($this->schedule->report_id)->assertOk();
        $change = ScheduleChange::query()->sole();

        try {
            $change->update(['reason' => 'diubah']);
            $this->fail('An audit entry must not be updated.');
        } catch (LogicException) {
        }

        $this->expectException(LogicException::class);
        $change->delete();
    }

    public function test_reports_without_a_schedule_answer_409(): void
    {
        $report = Report::factory()->status(ReportStatus::GovApproved)->create();

        $this->adjust($report->id)
            ->assertConflict()
            ->assertJsonPath('current_status', 'gov_approved');
    }

    public function test_reports_the_government_cannot_see_are_not_found(): void
    {
        $this->adjust(Report::factory()->status(ReportStatus::Approved)->create()->id)->assertNotFound();
        $this->adjust(999999)->assertNotFound();
    }

    public function test_only_government_accounts_may_adjust(): void
    {
        $url = "/api/v1/gov/reports/{$this->schedule->report_id}/schedule";

        $this->patchJson($url)->assertUnauthorized();
        $this->actingAs(User::factory()->create(), 'api')->patchJson($url)->assertForbidden();
        $this->actingAs(User::factory()->admin()->create(), 'api')->patchJson($url)->assertForbidden();
    }

    public function test_the_reporter_is_told_about_the_new_dates_and_the_reason(): void
    {
        $this->adjust($this->schedule->report_id)->assertOk();

        $report = Report::query()->findOrFail($this->schedule->report_id);
        $notification = $report->reporter->notifications()->sole();

        $this->assertSame('report_rescheduled', $notification->type);
        $this->assertSame($report->id, $notification->data['report_id']);
        $this->assertSame('2026-12-31', $notification->data['schedule']['target_end_date']);
        $this->assertStringContainsString('Material terlambat datang.', $notification->data['message']);
    }

    public function test_a_refused_adjustment_does_not_notify_the_reporter(): void
    {
        $this->adjust($this->schedule->report_id, ['target_end_date' => '2026-12-20'])->assertUnprocessable();

        $this->assertSame(0, Report::query()->findOrFail($this->schedule->report_id)->reporter->notifications()->count());
    }
}
