<?php

namespace App\Modules\Report\Services;

use App\Modules\Report\Contracts\ReportDuplicates;
use App\Modules\Report\Models\Report;
use App\Modules\Report\Repositories\ReportDuplicateRepository;

class EloquentReportDuplicates implements ReportDuplicates
{
    public function __construct(private readonly ReportDuplicateRepository $reports) {}

    public function findActiveDuplicateOf(Report $report): ?Report
    {
        return $report->content_hash === null ? null : $this->reports->findActive($report);
    }
}
