<?php

namespace App\Modules\Government\Services;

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
    ) {}

    /**
     * @return LengthAwarePaginator<int, Report>
     */
    public function list(?ReportStatus $status, int $perPage): LengthAwarePaginator
    {
        return $this->reports->paginate($status, $perPage);
    }

    /**
     * Forwarded reports waiting for approval. Approving takes a report out of `forwarded`,
     * so it leaves the queue on the next request without any manual move.
     *
     * @return LengthAwarePaginator<int, Report>
     */
    public function queue(int $perPage): LengthAwarePaginator
    {
        return $this->reports->paginateAwaitingApproval($perPage);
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
