<?php

namespace App\Modules\Report\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ReportResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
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
            'photos' => ReportPhotoResource::collection($this->whenLoaded('photos')),
            'likes_count' => $this->likes_count,
            'liked_by_me' => $this->whenHas('liked_by_me'),
            'reporter' => $this->whenLoaded('reporter', fn () => [
                'id' => $this->reporter->id,
                'name' => $this->reporter->name,
            ]),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
