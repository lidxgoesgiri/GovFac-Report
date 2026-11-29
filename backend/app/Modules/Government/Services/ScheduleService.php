<?php

namespace App\Modules\Government\Services;

use App\Modules\Auth\Models\User;
use App\Modules\Government\Models\Schedule;
use App\Modules\Government\Repositories\ScheduleRepository;
use App\Modules\Report\Contracts\ReportReview;
use App\Modules\Report\Contracts\ReportStatusService;
use App\Modules\Report\Models\Report;
use App\Modules\Shared\Enums\ReportStatus;
use App\Modules\Shared\Exceptions\InvalidStatusTransition;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;

class ScheduleService
{
    public function __construct(
        private readonly GovReportService $reports,
        private readonly ReportReview $anyReport,
        private readonly ScheduleRepository $schedules,
        private readonly ReportStatusService $statuses,
    ) {}

    /**
     * Sets the work schedule of an approved report, which moves it to `scheduled`.
     * A report has one schedule: once scheduled the status no longer allows it, so a
     * second attempt answers 409.
     *
     * @throws ModelNotFoundException
     * @throws InvalidStatusTransition when the report is not `gov_approved`
     */
    public function create(User $government, int $reportId, string $startDate, string $targetEndDate, string $executorName, ?string $note): GovReportDetail
    {
        $report = $this->reports->findVisibleOrFail($reportId);

        if ($report->status !== ReportStatus::GovApproved) {
            throw new InvalidStatusTransition(
                $report->status,
                ReportStatus::Scheduled,
                sprintf('Jadwal hanya bisa dibuat untuk laporan berstatus gov_approved, bukan %s.', $report->status->value),
            );
        }

        DB::transaction(function () use ($government, $report, $startDate, $targetEndDate, $executorName, $note): void {
            $this->statuses->transition($report, ReportStatus::Scheduled, $government);
            $this->schedules->create($report->getKey(), $government->getKey(), $startDate, $targetEndDate, $executorName, $note);
        });

        return $this->reports->detail($reportId);
    }

    /**
     * Any report regardless of status, for the caller to authorize with the report policy.
     *
     * @throws ModelNotFoundException
     */
    public function findReportOrFail(int $reportId): Report
    {
        return $this->anyReport->findDetail($reportId)
            ?? throw (new ModelNotFoundException)->setModel(Report::class, [$reportId]);
    }

    public function scheduleFor(Report $report): ?Schedule
    {
        return $this->schedules->findForReport($report->getKey());
    }
}
