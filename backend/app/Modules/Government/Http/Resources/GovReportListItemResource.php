<?php

namespace App\Modules\Government\Http\Resources;

use App\Modules\Report\Models\Report;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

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
            'status' => $this->status->value,
            'criticality' => $this->criticality?->value,
            'tags' => $this->tags->pluck('name')->values(),
            'photos' => $photo === null ? [] : [['id' => $photo->id, 'url' => $this->photoUrl($photo->path)]],
            'likes_count' => $this->likes_count,
            'reporter' => ['id' => $this->reporter->id, 'name' => $this->reporter->name],
            'pdf_url' => route('reports.pdf', ['id' => $this->id]),
            'forwarded_at' => $this->whenHas('forwarded_at', fn (?string $at) => $at === null ? null : CarbonImmutable::parse($at, 'UTC')),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }

    private function photoUrl(string $path): string
    {
        $disk = Storage::disk(config('filesystems.default'));

        return $disk->providesTemporaryUrls()
            ? $disk->temporaryUrl($path, now()->addMinutes(15))
            : $disk->url($path);
    }
}
