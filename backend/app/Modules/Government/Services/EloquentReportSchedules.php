<?php

namespace App\Modules\Government\Services;

use App\Modules\Government\Contracts\ReportSchedules;
use App\Modules\Government\Contracts\ScheduleSummary;
use App\Modules\Government\Models\Schedule;
use App\Modules\Government\Repositories\ScheduleRepository;

class EloquentReportSchedules implements ReportSchedules
{
    public function __construct(private readonly ScheduleRepository $schedules) {}

    public function forReport(int $reportId): ?ScheduleSummary
    {
        $schedule = $this->schedules->findForReport($reportId);

        return $schedule === null ? null : self::summary($schedule);
    }

    public function forReports(array $reportIds): array
    {
        return $this->schedules->forReports($reportIds)
            ->mapWithKeys(fn (Schedule $schedule): array => [$schedule->report_id => self::summary($schedule)])
            ->all();
    }

    private static function summary(Schedule $schedule): ScheduleSummary
    {
        return new ScheduleSummary(
            startDate: $schedule->start_date->toDateString(),
            targetEndDate: $schedule->target_end_date->toDateString(),
            executorName: $schedule->executor_name,
        );
    }
}
