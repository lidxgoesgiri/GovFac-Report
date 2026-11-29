<?php

namespace App\Modules\Report\Repositories;

use App\Modules\Report\Contracts\GovernmentReports;
use App\Modules\Report\Models\Report;
use App\Modules\Shared\Enums\ReportStatus;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

class GovernmentReportRepository
{
    /**
     * @return LengthAwarePaginator<int, Report>
     */
    public function paginate(?ReportStatus $status, int $perPage): LengthAwarePaginator
    {
        return $this->visible()
            ->with(['photos', 'tags', 'reporter:id,name'])
            ->when($status !== null, fn (Builder $query) => $query->where('status', $status))
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    public function findVisible(int $reportId): ?Report
    {
        return $this->visible()
            ->with(['photos', 'tags', 'reporter:id,name'])
            ->find($reportId);
    }

    /**
     * @return Builder<Report>
     */
    private function visible(): Builder
    {
        return Report::query()->whereIn('status', GovernmentReports::VISIBLE_STATUSES);
    }
}
