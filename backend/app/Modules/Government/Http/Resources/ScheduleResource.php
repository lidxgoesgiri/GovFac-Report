<?php

namespace App\Modules\Government\Http\Resources;

use App\Modules\Government\Models\Schedule;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A work schedule. Dates use YYYY-MM-DD as the API contract requires.
 *
 * @mixin Schedule
 */
class ScheduleResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'start_date' => $this->start_date->toDateString(),
            'target_end_date' => $this->target_end_date->toDateString(),
            'executor_name' => $this->executor_name,
            'note' => $this->note,
            'changes' => ScheduleChangeResource::collection($this->whenLoaded('changes')),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
