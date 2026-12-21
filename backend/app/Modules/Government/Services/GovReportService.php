<?php

namespace App\Modules\Government\Services;

use App\Modules\Government\Contracts\ReportSchedules;
use App\Modules\Government\Repositories\GovApprovalRepository;
use App\Modules\Government\Repositories\ScheduleRepository;
use App\Modules\Report\Contracts\GovernmentReports;
use App\Modules\Report\Models\Report;
use App\Modules\Shared\Enums\ReportStatus;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;

class GovReportService
{
    public function __construct(
        private readonly GovernmentReports $reports,
        private readonly GovApprovalRepository $approvals,
        private readonly ScheduleRepository $schedules,
        private readonly ReportSchedules $summaries,
    ) {}

    /**
     * @return LengthAwarePaginator<int, Report>
     */
    public function list(?ReportStatus $status, int $perPage, ?string $search = null): LengthAwarePaginator
    {
        return $this->withSchedules($this->reports->paginate($status, $perPage, $search));
    }

    /**
     * Gives each report a `schedule` attribute: a ScheduleSummary, or null before one is set.
     *
     * @param  LengthAwarePaginator<int, Report>  $page
     * @return LengthAwarePaginator<int, Report>
     */
    public function withSchedules(LengthAwarePaginator $page): LengthAwarePaginator
    {
        $schedules = $this->summaries->forReports(array_map(fn (Report $report): int => $report->getKey(), $page->items()));

        foreach ($page->items() as $report) {
            $report->setAttribute('schedule', $schedules[$report->getKey()] ?? null);
        }

        return $page;
    }

    /**
     * Forwarded reports waiting for approval. Approving takes a report out of `forwarded`,
     * so it leaves the queue on the next request without any manual move.
     *
     * @return LengthAwarePaginator<int, Report>
     */
    public function queue(int $perPage, ?string $search = null): LengthAwarePaginator
    {
        return $this->reports->paginateAwaitingApproval($perPage, $search);
    }

    /**
     * @throws ModelNotFoundException
     */
    public function detail(int $reportId): GovReportDetail
    {
        $report = $this->findVisibleOrFail($reportId);

        return new GovReportDetail(
            $report,
            $this->approvals->findForReport($reportId),
            $this->schedules->findForReport($reportId),
        );
    }

    /**
     * Reports the government may not see get the same 404 as missing ones.
     *
     * @throws ModelNotFoundException
     */
    public function findVisibleOrFail(int $reportId): Report
    {
        return $this->reports->findVisible($reportId)
            ?? throw (new ModelNotFoundException)->setModel(Report::class, [$reportId]);
    }
}
