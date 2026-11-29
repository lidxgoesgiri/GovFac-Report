<?php

namespace App\Modules\Government\Http\Resources;

use App\Modules\Government\Services\GovReportDetail;
use App\Modules\Report\Models\ReportPhoto;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * The report object from the API contract, as the government sees it, with its approval.
 *
 * @property GovReportDetail $resource
 */
class GovReportResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $report = $this->resource->report;
        $approval = $this->resource->approval;

        return [
            'id' => $report->id,
            'code' => $report->code,
            'title' => $report->title,
            'description' => $report->description,
            'status' => $report->status->value,
            'criticality' => $report->criticality?->value,
            'revision' => $report->revision,
            'tags' => $report->tags->pluck('name')->values(),
            'photos' => $report->photos->map(fn (ReportPhoto $photo): array => [
                'id' => $photo->id,
                'url' => $this->fileUrl($photo->path),
            ])->values(),
            'likes_count' => $report->likes_count,
            'reporter' => ['id' => $report->reporter->id, 'name' => $report->reporter->name],
            'pdf_url' => route('reports.pdf', ['id' => $report->id]),
            'gov_approval' => $approval === null ? null : [
                'signer_name' => $approval->signer_name,
                'signer_title' => $approval->signer_title,
                'signature_url' => $this->fileUrl($approval->signature_path),
                'document_hash' => $approval->document_hash,
                'signed_at' => $approval->signed_at,
            ],
            'schedule' => $this->resource->schedule === null ? null : new ScheduleResource($this->resource->schedule),
            'created_at' => $report->created_at,
            'updated_at' => $report->updated_at,
        ];
    }

    private function fileUrl(string $path): string
    {
        $disk = Storage::disk(config('filesystems.default'));

        return $disk->providesTemporaryUrls()
            ? $disk->temporaryUrl($path, now()->addMinutes(15))
            : $disk->url($path);
    }
}
