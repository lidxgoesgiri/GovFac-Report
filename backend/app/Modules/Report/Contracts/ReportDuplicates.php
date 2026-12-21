<?php

namespace App\Modules\Report\Contracts;

use App\Modules\Report\Models\Report;

/**
 * Finds a report the same person already sent and that is still being handled.
 */
interface ReportDuplicates
{
    /**
     * The reporter's other report with the same title and description at the same spot.
     * `rejected`, `cancelled` and `scheduled` reports don't count: their flow has ended.
     */
    public function findActiveDuplicateOf(Report $report): ?Report;
}
