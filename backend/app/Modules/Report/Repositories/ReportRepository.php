<?php

namespace App\Modules\Report\Repositories;

use App\Modules\Auth\Models\User;
use App\Modules\Report\Models\Report;
use App\Modules\Report\Models\ReportPhoto;
use App\Modules\Report\Support\ReportFingerprint;
use App\Modules\Shared\Enums\ReportStatus;

class ReportRepository
{
    public function create(
        User $actor,
        string $title,
        string $description,
        ?float $latitude = null,
        ?float $longitude = null,
        ?string $location = null,
    ): Report {
        $report = new Report([
            'reporter_id' => $actor->id,
            'title' => $title,
            'description' => $description,
            'latitude' => $latitude,
            'longitude' => $longitude,
            'location' => $location,
            'revision' => 1,
        ]);
        $report->status = ReportStatus::AiValidation;
        $report->content_hash = ReportFingerprint::of($title, $description);
        $report->save();

        return $report;
    }

    public function assignCode(Report $report, string $code): void
    {
        $report->code = $code;
        $report->save();
    }

    public function updateContent(Report $report, string $title, string $description): void
    {
        $report->title = $title;
        $report->description = $description;
        $report->save();
    }

    /** @param array{path: string, mime: string, size: int} $photo */
    public function addPhoto(Report $report, array $photo, int $sortOrder): ReportPhoto
    {
        return $report->photos()->create([...$photo, 'sort_order' => $sortOrder]);
    }

    /** @param array<int> $tagIds */
    public function syncTags(Report $report, array $tagIds): void
    {
        $report->tags()->sync($tagIds);
    }

    public function loadRelations(Report $report): Report
    {
        return $report->load(['photos', 'tags', 'reporter:id,name']);
    }
}
