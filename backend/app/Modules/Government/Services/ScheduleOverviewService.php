<?php

namespace App\Modules\Government\Services;

use App\Modules\Government\Repositories\ScheduleAuditRepository;
use App\Modules\Government\Repositories\ScheduleRepository;
use App\Modules\Report\Models\Report;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Schedules across all reports. ScheduleService handles the schedule of one report.
 */
class ScheduleOverviewService
{
    public function __construct(
        private readonly ScheduleRepository $schedules,
        private readonly ScheduleAuditRepository $audit,
        private readonly GovReportService $reports,
    ) {}

    /**
     * Reports whose repair has not passed its target date yet, earliest start first.
     *
     * @return LengthAwarePaginator<int, Report>
     */
    public function current(string $today, int $perPage): LengthAwarePaginator
    {
        return $this->reports->withSchedules($this->schedules->paginateReportsDueFrom($today, $perPage));
    }

    /**
     * @return LengthAwarePaginator<int, ScheduleAuditEntry>
     */
    public function auditLog(int $perPage): LengthAwarePaginator
    {
        return $this->audit->paginate($perPage);
    }
}
