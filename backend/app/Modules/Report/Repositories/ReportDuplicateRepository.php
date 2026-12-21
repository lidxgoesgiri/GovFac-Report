<?php

namespace App\Modules\Report\Repositories;

use App\Modules\Report\Models\Report;
use App\Modules\Shared\Enums\ReportStatus;
use Illuminate\Database\Eloquent\Builder;

class ReportDuplicateRepository
{
    /** About 55 metres, so two pins dropped on the same damage still match. */
    private const SAME_SPOT_DEGREES = 0.0005;

    private const PAST_VALIDATION = [
        ReportStatus::AdminReview,
        ReportStatus::Approved,
        ReportStatus::Forwarded,
        ReportStatus::GovApproved,
    ];

    public function findActive(Report $report): ?Report
    {
        return Report::query()
            ->where('reporter_id', $report->reporter_id)
            ->where('content_hash', $report->content_hash)
            ->whereKeyNot($report->getKey())
            // Of two reports still waiting for the AI only the later one is the duplicate,
            // otherwise a double submit would reject both.
            ->where(fn (Builder $query) => $query
                ->whereIn('status', self::PAST_VALIDATION)
                ->orWhere(fn (Builder $waiting) => $waiting
                    ->where('status', ReportStatus::AiValidation)
                    ->where('id', '<', $report->getKey())))
            ->when(
                $report->latitude !== null && $report->longitude !== null,
                fn (Builder $query) => $query->where(fn (Builder $spot) => $spot
                    ->whereNull('latitude')
                    ->orWhere(fn (Builder $near) => $near
                        ->whereBetween('latitude', $this->around($report->latitude))
                        ->whereBetween('longitude', $this->around($report->longitude)))),
            )
            ->orderBy('id')
            ->first();
    }

    /**
     * @return array{float, float}
     */
    private function around(float $degrees): array
    {
        return [$degrees - self::SAME_SPOT_DEGREES, $degrees + self::SAME_SPOT_DEGREES];
    }
}
