<?php

namespace App\Modules\Report\Contracts;

/**
 * Whether someone already supports a report. Implemented by the Community module, which owns the likes.
 */
interface ReportLikeLookup
{
    public function likedBy(int $reportId, int $userId): bool;
}
