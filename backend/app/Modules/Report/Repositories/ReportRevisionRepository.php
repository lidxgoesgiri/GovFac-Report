<?php

namespace App\Modules\Report\Repositories;

use App\Modules\Report\Models\Report;
use App\Modules\Report\Models\ReportPhoto;

class ReportRevisionRepository
{
    public function revise(
        Report $report,
        string $title,
        string $description,
        ?float $latitude = null,
        ?float $longitude = null,
        ?string $location = null,
        bool $updateLocation = false,
    ): void {
        $attributes = ['title' => $title, 'description' => $description];

        if ($updateLocation) {
            $attributes['latitude'] = $latitude;
            $attributes['longitude'] = $longitude;
            $attributes['location'] = $location;
        }

        $report->fill($attributes);
        $report->revision++;
        $report->save();
    }

    /**
     * @return list<string> paths of the removed photos, for deleting the files after commit
     */
    public function removePhotos(Report $report): array
    {
        $photos = ReportPhoto::query()->where('report_id', $report->getKey());
        $paths = $photos->clone()->pluck('path')->all();
        $photos->delete();

        return $paths;
    }
}
