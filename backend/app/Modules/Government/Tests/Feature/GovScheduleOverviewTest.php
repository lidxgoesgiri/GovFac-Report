<?php

namespace App\Modules\Government\Tests\Feature;

use App\Modules\Auth\Models\User;
use App\Modules\Government\Models\Schedule;
use App\Modules\Report\Models\Report;
use App\Modules\Shared\Enums\Criticality;
use App\Modules\Shared\Enums\ReportStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class GovScheduleOverviewTest extends TestCase
{
    use RefreshDatabase;

    private User $government;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-10 03:00:00');

        $this->government = User::factory()->government()->create(['name' => 'Ir. Siti Rahma']);
    }

    private function schedule(string $start, string $end): Schedule
    {
        return Schedule::factory()->create([
            'start_date' => $start,
            'target_end_date' => $end,
            'executor_name' => 'CV Karya',
            'created_by' => $this->government->id,
        ]);
    }

    public function test_the_schedule_list_shows_unfinished_work_earliest_start_first(): void
    {
        $later = $this->schedule('2026-12-20', '2026-12-30');
        $running = $this->schedule('2026-12-01', '2026-12-10');
        $this->schedule('2026-11-01', '2026-12-09');

        $this->actingAs($this->government, 'api')
            ->getJson('/api/v1/gov/schedules')
            ->assertOk()
            ->assertJsonPath('data.*.id', [$running->report_id, $later->report_id])
            ->assertJsonPath('data.0.schedule', ['start_date' => '2026-12-01', 'target_end_date' => '2026-12-10', 'executor_name' => 'CV Karya'])
            ->assertJsonPath('meta.total', 2);
    }

    public function test_the_report_list_carries_the_schedule_and_can_be_searched(): void
    {
        $scheduled = $this->schedule('2026-12-20', '2026-12-30');
        $approved = Report::factory()->status(ReportStatus::GovApproved)->create(['title' => 'Jembatan retak di Wonokromo']);

        $this->actingAs($this->government, 'api')
            ->getJson('/api/v1/gov/reports?status=scheduled')
            ->assertOk()
            ->assertJsonPath('data.0.id', $scheduled->report_id)
            ->assertJsonPath('data.0.schedule.start_date', '2026-12-20');

        $this->getJson('/api/v1/gov/reports?q=wonokromo')
            ->assertOk()
            ->assertJsonPath('data.*.id', [$approved->id])
            ->assertJsonPath('data.0.schedule', null);
    }

    public function test_the_queue_can_be_searched_and_keeps_its_order(): void
    {
        $low = Report::factory()->status(ReportStatus::Forwarded)->create(['title' => 'Lampu padam', 'criticality' => Criticality::Low]);
        $high = Report::factory()->status(ReportStatus::Forwarded)->create(['title' => 'Tiang LAMPU roboh', 'criticality' => Criticality::High]);
        Report::factory()->status(ReportStatus::Forwarded)->create(['title' => 'Jalan berlubang']);

        $this->actingAs($this->government, 'api')
            ->getJson('/api/v1/gov/reports/queue?q=lampu')
            ->assertOk()
            ->assertJsonPath('data.*.id', [$high->id, $low->id]);
    }

    public function test_the_audit_log_lists_every_schedule_and_change_newest_first(): void
    {
        $schedule = $this->schedule('2026-12-20', '2026-12-30');

        Carbon::setTestNow('2026-12-11 03:00:00');
        $other = User::factory()->government()->create(['name' => 'Budi Pemkot']);
        $this->actingAs($other, 'api')->patchJson("/api/v1/gov/reports/{$schedule->report_id}/schedule", [
            'start_date' => '2026-12-22',
            'target_end_date' => '2027-01-05',
            'reason' => 'Material terlambat datang.',
        ])->assertOk();

        Carbon::setTestNow('2026-12-12 03:00:00');
        $newest = $this->schedule('2026-12-25', '2026-12-28');

        $this->actingAs($this->government, 'api')
            ->getJson('/api/v1/gov/audit-log')
            ->assertOk()
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('data.*.type', ['scheduled', 'rescheduled', 'scheduled'])
            ->assertJsonPath('data.0.report.id', $newest->report_id)
            ->assertJsonPath('data.1.actor.name', 'Budi Pemkot')
            ->assertJsonPath('data.1.old_start_date', '2026-12-20')
            ->assertJsonPath('data.1.start_date', '2026-12-22')
            ->assertJsonPath('data.1.reason', 'Material terlambat datang.')
            // The first entry keeps the dates agreed on at that time.
            ->assertJsonPath('data.2.actor.name', 'Ir. Siti Rahma')
            ->assertJsonPath('data.2.start_date', '2026-12-20')
            ->assertJsonPath('data.2.target_end_date', '2026-12-30')
            ->assertJsonPath('data.2.reason', null);

        $this->getJson('/api/v1/gov/audit-log?per_page=2&page=2')
            ->assertOk()
            ->assertJsonPath('data.*.id', ["schedule-{$schedule->id}"]);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function endpoints(): array
    {
        return ['schedules' => ['/api/v1/gov/schedules'], 'audit log' => ['/api/v1/gov/audit-log']];
    }

    #[DataProvider('endpoints')]
    public function test_only_the_government_reaches_the_overview(string $url): void
    {
        $this->getJson($url)->assertUnauthorized();
        $this->actingAs(User::factory()->create(), 'api')->getJson($url)->assertForbidden();
        $this->actingAs(User::factory()->admin()->create(), 'api')->getJson($url)->assertForbidden();
    }
}
