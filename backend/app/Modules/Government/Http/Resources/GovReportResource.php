<?php

namespace App\Modules\Government\Http\Resources;

use App\Modules\Report\Models\Report;
use App\Modules\Report\Models\ReportPhoto;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * The report object from the API contract, as the government sees it.
 *
 * @mixin Report
 */
class GovReportResource extends JsonResource
{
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
            'status' => $this->status->value,
            'criticality' => $this->criticality?->value,
            'revision' => $this->revision,
            'tags' => $this->tags->pluck('name')->values(),
            'photos' => $this->photos->map(fn (ReportPhoto $photo): array => [
                'id' => $photo->id,
                'url' => $this->photoUrl($photo->path),
            ])->values(),
            'likes_count' => $this->likes_count,
            'reporter' => ['id' => $this->reporter->id, 'name' => $this->reporter->name],
            'pdf_url' => route('reports.pdf', ['id' => $this->id]),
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
