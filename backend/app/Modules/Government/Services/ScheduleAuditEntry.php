<?php

namespace App\Modules\Government\Services;

use App\Modules\Government\Models\Schedule;
use App\Modules\Government\Models\ScheduleChange;

/**
 * One line of the audit log: a schedule was set ($change is null) or its dates were moved.
 */
final readonly class ScheduleAuditEntry
{
    public function __construct(
        public Schedule $schedule,
        public ?ScheduleChange $change = null,
    ) {}

    /**
     * The dates agreed on first. The schedule itself only keeps the current ones.
     *
     * @return array{string, string} start and target end, YYYY-MM-DD
     */
    public function originalDates(): array
    {
        $first = $this->schedule->changes->first();

        return $first === null
            ? [$this->schedule->start_date->toDateString(), $this->schedule->target_end_date->toDateString()]
            : [$first->old_start_date->toDateString(), $first->old_target_end_date->toDateString()];
    }
}
