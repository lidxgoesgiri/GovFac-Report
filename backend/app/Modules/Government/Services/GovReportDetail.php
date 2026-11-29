<?php

namespace App\Modules\Government\Services;

use App\Modules\Government\Models\GovApproval;
use App\Modules\Government\Models\Schedule;
use App\Modules\Report\Models\Report;

/**
 * A report together with what the government added to it.
 */
final readonly class GovReportDetail
{
    public function __construct(
        public Report $report,
        public ?GovApproval $approval,
        public ?Schedule $schedule = null,
    ) {}
}
