<?php

namespace App\Modules\Report\Services;

use App\Modules\Auth\Models\User;
use App\Modules\Report\Contracts\ReportCreator;
use App\Modules\Report\Contracts\ReportStatusService;
use App\Modules\Report\Models\Report;
use App\Modules\Report\Repositories\ReportRepository;
use App\Modules\Report\Repositories\TagRepository;
use App\Modules\Shared\Enums\ReportStatus;
use Illuminate\Support\Facades\DB;

class EloquentReportCreator implements ReportCreator
{
    public const HOTLINE_SOURCE = 'hotline';

    public function __construct(
        private readonly ReportRepository $reports,
        private readonly TagRepository $tags,
        private readonly ReportCodeGenerator $codes,
        private readonly ReportStatusService $statuses,
    ) {}

    /**
     * @param  array{title: string, description: string, tags: list<string>, latitude?: float|null, longitude?: float|null, location?: string|null}  $data
     */
    public function createFromHotline(User $actor, array $data): Report
    {
        return DB::transaction(function () use ($actor, $data): Report {
            $report = $this->reports->create(
                $actor,
                $data['title'],
                $data['description'],
                $data['latitude'] ?? null,
                $data['longitude'] ?? null,
                $data['location'] ?? null,
            );
            $this->reports->assignCode($report, $this->codes->generate($report->id, $report->created_at));

            $normalizedTags = array_values(array_unique(array_filter(
                array_map(
                    fn (string $tag): string => mb_strtolower(ltrim(trim($tag), '#')),
                    $data['tags'],
                ),
                fn (string $tag): bool => $tag !== '',
            )));

            $tagIds = [];
            foreach ($normalizedTags as $name) {
                $tagIds[] = $this->tags->firstOrCreate($name)->id;
            }
            $this->reports->syncTags($report, $tagIds);

            $this->statuses->initialize(
                report: $report,
                actor: $actor,
                initialStatus: ReportStatus::AdminReview,
                note: self::HOTLINE_SOURCE,
            );

            return $this->reports->loadRelations($report);
        });
    }
}
