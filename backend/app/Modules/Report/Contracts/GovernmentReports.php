<?php

namespace App\Modules\Report\Contracts;

use App\Modules\Report\Models\Report;
use App\Modules\Shared\Enums\ReportStatus;
use App\Modules\Shared\Support\Pagination;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Read access to reports for the Government module.
 *
 * The government only ever sees reports the admin forwarded: anything else is invisible,
 * even when asked for by ID. Status changes still go through ReportStatusService.
 */
interface GovernmentReports
{
    public const VISIBLE_STATUSES = [
        ReportStatus::Forwarded,
        ReportStatus::GovApproved,
        ReportStatus::Scheduled,
    ];

    /**
     * Visible reports, most recently changed first.
     *
     * @param  ReportStatus|null  $status  one of VISIBLE_STATUSES, or null for all of them
     * @param  string|null  $search  matched against code, title and description, case-insensitive
     * @return LengthAwarePaginator<int, Report> with photos, tags and reporter loaded
     */
    public function paginate(?ReportStatus $status = null, int $perPage = Pagination::DEFAULT_PER_PAGE, ?string $search = null): LengthAwarePaginator;

    /**
     * The government's work queue: `forwarded` reports waiting for approval, highest
     * criticality first (unknown criticality last), then most liked, then longest waiting.
     *
     * @param  string|null  $search  as in paginate()
     * @return LengthAwarePaginator<int, Report> with photos, tags and reporter loaded
     */
    public function paginateAwaitingApproval(int $perPage = Pagination::DEFAULT_PER_PAGE, ?string $search = null): LengthAwarePaginator;

    /**
     * The report when the government may see it; null when it is missing or not visible.
     *
     * @return Report|null with photos, tags and reporter loaded
     */
    public function findVisible(int $reportId): ?Report;
}
