<?php

namespace App\Modules\Government\Contracts;

/**
 * The public part of a work schedule, for other modules such as Community and Notification.
 */
final readonly class ScheduleSummary
{
    /**
     * @param  string  $startDate  YYYY-MM-DD
     * @param  string  $targetEndDate  YYYY-MM-DD
     */
    public function __construct(
        public string $startDate,
        public string $targetEndDate,
        public string $executorName,
    ) {}

    /**
     * @return array{start_date: string, target_end_date: string, executor_name: string}
     */
    public function toArray(): array
    {
        return [
            'start_date' => $this->startDate,
            'target_end_date' => $this->targetEndDate,
            'executor_name' => $this->executorName,
        ];
    }
}
