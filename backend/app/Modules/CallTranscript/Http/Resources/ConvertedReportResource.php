<?php

namespace App\Modules\CallTranscript\Http\Resources;

use App\Modules\CallTranscript\Models\Call;
use App\Modules\Report\Models\Report;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Laporan yang baru dibuat dari panggilan hotline.
 *
 * @mixin Report
 */
class ConvertedReportResource extends JsonResource
{
    public function __construct(
        Report $resource,
        private readonly Call $call,
    ) {
        parent::__construct($resource);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'title' => $this->title,
            'description' => $this->description,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'location' => $this->location,
            'status' => $this->status->value,
            'criticality' => $this->criticality?->value,
            'revision' => $this->revision,
            'tags' => $this->whenLoaded('tags', fn () => $this->tags->pluck('name')->values()),
            'photos' => [],
            'likes_count' => $this->likes_count,
            'reporter' => $this->whenLoaded('reporter', fn () => [
                'id' => $this->reporter->id,
                'name' => $this->reporter->name,
            ]),
            'call_id' => $this->call->id,
            'converted_by' => $this->call->converted_by,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
