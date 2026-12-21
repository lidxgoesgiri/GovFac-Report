<?php

namespace App\Modules\Report\Repositories;

use App\Modules\Report\Contracts\GovernmentReports;
use App\Modules\Report\Models\Report;
use App\Modules\Report\Models\ReportStatusHistory;
use App\Modules\Report\Repositories\Concerns\SearchesReports;
use App\Modules\Shared\Enums\Criticality;
use App\Modules\Shared\Enums\ReportStatus;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

class GovernmentReportRepository
{
    use SearchesReports;

    /**
     * @return LengthAwarePaginator<int, Report>
     */
    public function paginate(?ReportStatus $status, int $perPage, ?string $search): LengthAwarePaginator
    {
        return $this->visible()
            ->with(['photos', 'tags', 'reporter:id,name'])
            ->when($status !== null, fn (Builder $query) => $query->where('status', $status))
            ->when($search !== null, fn (Builder $query) => $this->search($query, $search))
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * @return LengthAwarePaginator<int, Report>
     */
    public function paginateAwaitingApproval(int $perPage, ?string $search): LengthAwarePaginator
    {
        $forwardedAt = ReportStatusHistory::query()
            ->selectRaw('max(created_at)')
            ->whereColumn('report_id', 'reports.id')
            ->where('to_status', ReportStatus::Forwarded);

        return Report::query()
            ->select('reports.*')
            ->selectSub($forwardedAt, 'forwarded_at')
            ->with(['photos', 'tags', 'reporter:id,name'])
            ->where('status', ReportStatus::Forwarded)
            ->when($search !== null, fn (Builder $query) => $this->search($query, $search))
            ->orderByRaw(
                'case criticality when ? then 0 when ? then 1 when ? then 2 else 3 end',
                [Criticality::High->value, Criticality::Medium->value, Criticality::Low->value],
            )
            ->orderByDesc('likes_count')
            ->orderBy('forwarded_at')
            ->orderBy('id')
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
