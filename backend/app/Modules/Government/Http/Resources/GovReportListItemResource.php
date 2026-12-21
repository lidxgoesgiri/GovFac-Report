<?php

namespace App\Modules\Government\Http\Resources;

use App\Modules\Government\Contracts\ScheduleSummary;
use App\Modules\Report\Models\Report;
use App\Modules\Shared\Support\FileUrl;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A list item of the government dashboard: no description and only the first photo.
 *
 * @mixin Report
 */
class GovReportListItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $photo = $this->photos->first();

        return [
            'id' => $this->id,
            'code' => $this->code,
            'title' => $this->title,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'location' => $this->location,
            'status' => $this->status->value,
            'criticality' => $this->criticality?->value,
            'tags' => $this->tags->pluck('name')->values(),
            'photos' => $photo === null ? [] : [['id' => $photo->id, 'url' => FileUrl::for($photo->path)]],
            'likes_count' => $this->likes_count,
            'reporter' => ['id' => $this->reporter->id, 'name' => $this->reporter->name],
            'schedule' => $this->whenHas('schedule', fn (?ScheduleSummary $schedule) => $schedule?->toArray()),
            'pdf_url' => route('reports.pdf', ['id' => $this->id]),
            'forwarded_at' => $this->whenHas('forwarded_at', fn (?string $at) => $at === null ? null : CarbonImmutable::parse($at, 'UTC')),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
