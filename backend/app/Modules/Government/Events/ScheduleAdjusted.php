<?php

namespace App\Modules\Government\Events;

use App\Modules\Report\Models\Report;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * The government moved the dates of a repair. Dates are YYYY-MM-DD.
 */
class ScheduleAdjusted implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly Report $report,
        public readonly string $startDate,
        public readonly string $targetEndDate,
        public readonly string $reason,
    ) {}
}
