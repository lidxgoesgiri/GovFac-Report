<?php

namespace App\Modules\Government\Tests\Feature;

use App\Modules\Auth\Models\User;
use App\Modules\Government\Models\Schedule;
use App\Modules\Report\Models\Report;
use App\Modules\Report\Models\ReportStatusHistory;
use App\Modules\Shared\Enums\ReportStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class GovScheduleTest extends TestCase
{
    use RefreshDatabase;

    private User $government;

    private Report $report;

    protected function setUp(): void
    {
        parent::setUp();
        // 23:30 UTC is already 1 December in Jakarta.
        Carbon::setTestNow('2026-11-30 23:30:00');

        $this->government = User::factory()->government()->create();
        $this->report = Report::factory()->status(ReportStatus::GovApproved)->create();
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function schedule(Report $report, array $overrides = []): TestResponse
    {
        return $this->actingAs($this->government, 'api')->postJson("/api/v1/gov/reports/{$report->id}/schedule", array_merge([
            'start_date' => '2026-12-01',
            'target_end_date' => '2026-12-14',
            'executor_name' => 'CV Jaya Abadi',
            'note' => 'Ganti tiga lampu.',
        ], $overrides));
    }

    public function test_the_government_schedules_an_approved_report_and_the_reporter_is_notified(): void
    {
        $this->schedule($this->report)
            ->assertCreated()
            ->assertJsonPath('data.status', 'scheduled')
            ->assertJsonPath('data.schedule.start_date', '2026-12-01')
            ->assertJsonPath('data.schedule.target_end_date', '2026-12-14')
            ->assertJsonPath('data.schedule.executor_name', 'CV Jaya Abadi')
            ->assertJsonPath('data.schedule.note', 'Ganti tiga lampu.');

        $history = ReportStatusHistory::query()->where('report_id', $this->report->id)->sole();
        $this->assertSame(ReportStatus::GovApproved, $history->from_status);
        $this->assertSame(ReportStatus::Scheduled, $history->to_status);
        $this->assertSame($this->government->id, $history->actor_id);

        $schedule = Schedule::query()->sole();
        $this->assertSame($this->government->id, $schedule->created_by);

        /** @var DatabaseNotification $notification */
        $notification = $this->report->reporter->notifications()->sole();
        $this->assertSame('report_scheduled', $notification->type);
        $this->assertSame($this->report->id, $notification->data['report_id']);
        $this->assertSame('2026-12-01', $notification->data['schedule']['start_date']);
    }

    public function test_the_schedule_shows_in_the_feed_and_on_the_report(): void
    {
        $this->schedule($this->report)->assertCreated();
        $viewer = User::factory()->create();

        $this->actingAs($viewer, 'api')
            ->getJson('/api/v1/feed')
            ->assertOk()
            ->assertJsonPath('data.0.id', $this->report->id)
            ->assertJsonPath('data.0.schedule.start_date', '2026-12-01')
            ->assertJsonPath('data.0.schedule.executor_name', 'CV Jaya Abadi');

        $this->actingAs($viewer, 'api')
            ->getJson("/api/v1/reports/{$this->report->id}/schedule")
            ->assertOk()
            ->assertJsonPath('data.target_end_date', '2026-12-14');
    }

    public function test_reports_without_a_schedule_show_null(): void
    {
        $this->actingAs($this->report->reporter, 'api')
            ->getJson("/api/v1/reports/{$this->report->id}/schedule")
            ->assertOk()
            ->assertJsonPath('data', null);

        $this->actingAs(User::factory()->create(), 'api')
            ->getJson('/api/v1/feed')
            ->assertJsonPath('data.0.schedule', null);
    }

    public function test_the_schedule_of_a_hidden_report_is_not_found_for_other_users(): void
    {
        $this->getJson("/api/v1/reports/{$this->report->id}/schedule")->assertUnauthorized();

        $hidden = Report::factory()->status(ReportStatus::AiValidation)->create();

        $this->actingAs(User::factory()->create(), 'api')
            ->getJson("/api/v1/reports/{$hidden->id}/schedule")
            ->assertNotFound();
    }

    public function test_the_start_date_cannot_be_in_the_past_and_the_end_cannot_precede_the_start(): void
    {
        $this->schedule($this->report, ['start_date' => '2026-11-30'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('start_date');

        $this->schedule($this->report, ['target_end_date' => '2026-11-30'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('target_end_date');

        $this->schedule($this->report, ['start_date' => '01-12-2026', 'executor_name' => ''])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['start_date', 'executor_name']);

        $this->schedule($this->report, ['target_end_date' => '2026-12-01'])->assertCreated();
    }

    public function test_a_report_has_only_one_schedule_and_it_cannot_be_deleted(): void
    {
        $this->schedule($this->report)->assertCreated();

        $this->schedule($this->report)
            ->assertConflict()
            ->assertJsonPath('current_status', 'scheduled');

        $this->assertSame(1, Schedule::query()->count());

        $this->expectException(LogicException::class);
        Schedule::query()->sole()->delete();
    }

    /**
     * @return array<string, array{ReportStatus}>
     */
    public static function visibleButNotApproved(): array
    {
        return ['forwarded' => [ReportStatus::Forwarded]];
    }

    #[DataProvider('visibleButNotApproved')]
    public function test_reports_not_yet_approved_by_the_government_answer_409(ReportStatus $status): void
    {
        $report = Report::factory()->status($status)->create();

        $this->schedule($report)->assertConflict();

        $this->assertSame(0, Schedule::query()->count());
    }

    public function test_reports_the_government_cannot_see_are_not_found(): void
    {
        $this->schedule(Report::factory()->status(ReportStatus::Approved)->create())->assertNotFound();
    }

    public function test_only_government_accounts_may_schedule(): void
    {
        $url = "/api/v1/gov/reports/{$this->report->id}/schedule";

        $this->postJson($url)->assertUnauthorized();
        $this->actingAs(User::factory()->create(), 'api')->postJson($url)->assertForbidden();
        $this->actingAs(User::factory()->admin()->create(), 'api')->postJson($url)->assertForbidden();
    }
}
