<?php

namespace App\Modules\Report\Contracts;

/**
 * Finds the government approval of a report. The Government module owns approvals and
 * binds the implementation, so the Report module never reads Government tables itself.
 */
interface ReportApprovalLookup
{
    public function approvalFor(int $reportId): ?ReportApproval;
}
