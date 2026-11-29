<?php

namespace App\Modules\Government\Contracts;

/**
 * Read access to work schedules for other modules.
 */
interface ReportSchedules
{
    public function forReport(int $reportId): ?ScheduleSummary;

    /**
     * @param  list<int>  $reportIds
     * @return array<int, ScheduleSummary> keyed by report ID; reports without a schedule are absent
     */
    public function forReports(array $reportIds): array;
}
