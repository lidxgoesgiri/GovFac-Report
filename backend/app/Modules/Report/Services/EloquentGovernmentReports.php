<?php

namespace App\Modules\Report\Services;

use App\Modules\Report\Contracts\GovernmentReports;
use App\Modules\Report\Models\Report;
use App\Modules\Report\Repositories\GovernmentReportRepository;
use App\Modules\Shared\Enums\ReportStatus;
use App\Modules\Shared\Support\Pagination;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class EloquentGovernmentReports implements GovernmentReports
{
    public function __construct(private readonly GovernmentReportRepository $reports) {}

    public function paginate(?ReportStatus $status = null, int $perPage = Pagination::DEFAULT_PER_PAGE, ?string $search = null): LengthAwarePaginator
    {
        return $this->reports->paginate($status, $perPage, $search);
    }

    public function paginateAwaitingApproval(int $perPage = Pagination::DEFAULT_PER_PAGE, ?string $search = null): LengthAwarePaginator
    {
        return $this->reports->paginateAwaitingApproval($perPage, $search);
    }

    public function findVisible(int $reportId): ?Report
    {
        return $this->reports->findVisible($reportId);
    }
}
