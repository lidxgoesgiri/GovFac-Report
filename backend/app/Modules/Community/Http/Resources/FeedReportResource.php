<?php

namespace App\Modules\Community\Http\Resources;

use App\Modules\Report\Models\Report;
use App\Modules\Shared\Support\FileUrl;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A feed item: the report object from the API contract without the description,
 * with only the first photo, and without any contact data of the reporter.
 *
 * @mixin Report
 */
class FeedReportResource extends JsonResource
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
            'liked_by_me' => (bool) $this->liked_by_me,
            'reporter' => ['id' => $this->reporter->id, 'name' => $this->reporter->name],
            'schedule' => $this->schedule?->toArray(),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
