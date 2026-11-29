<?php

namespace App\Modules\Government\Http\Resources;

use App\Modules\Government\Models\ScheduleChange;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One entry of the public schedule audit log.
 *
 * @mixin ScheduleChange
 */
class ScheduleChangeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'old_start_date' => $this->old_start_date->toDateString(),
            'old_target_end_date' => $this->old_target_end_date->toDateString(),
            'new_start_date' => $this->new_start_date->toDateString(),
            'new_target_end_date' => $this->new_target_end_date->toDateString(),
            'reason' => $this->reason,
            'changed_by' => ['id' => $this->changer->id, 'name' => $this->changer->name],
            'created_at' => $this->created_at,
        ];
    }
}
