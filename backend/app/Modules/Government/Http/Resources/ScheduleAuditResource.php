<?php

namespace App\Modules\Government\Http\Resources;

use App\Modules\Government\Services\ScheduleAuditEntry;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property ScheduleAuditEntry $resource
 */
class ScheduleAuditResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $schedule = $this->resource->schedule;
        $change = $this->resource->change;
        [$startDate, $targetEndDate] = $this->resource->originalDates();
        $actor = $change === null ? $schedule->creator : $change->changer;

        return [
            'id' => $change === null ? "schedule-{$schedule->id}" : "change-{$change->id}",
            'type' => $change === null ? 'scheduled' : 'rescheduled',
            'report' => ['id' => $schedule->report->id, 'code' => $schedule->report->code, 'title' => $schedule->report->title],
            'actor' => ['id' => $actor->id, 'name' => $actor->name],
            'executor_name' => $schedule->executor_name,
            'old_start_date' => $change?->old_start_date->toDateString(),
            'old_target_end_date' => $change?->old_target_end_date->toDateString(),
            'start_date' => $change?->new_start_date->toDateString() ?? $startDate,
            'target_end_date' => $change?->new_target_end_date->toDateString() ?? $targetEndDate,
            'reason' => $change?->reason,
            'created_at' => ($change ?? $schedule)->created_at,
        ];
    }
}
