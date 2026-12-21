<?php

namespace App\Modules\Government\Repositories;

use App\Modules\Government\Models\Schedule;
use App\Modules\Government\Models\ScheduleChange;
use App\Modules\Report\Models\Report;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

class ScheduleRepository
{
    public function create(int $reportId, int $creatorId, string $startDate, string $targetEndDate, string $executorName, ?string $note): Schedule
    {
        return Schedule::query()->create([
            'report_id' => $reportId,
            'start_date' => $startDate,
            'target_end_date' => $targetEndDate,
            'executor_name' => $executorName,
            'note' => $note,
            'created_by' => $creatorId,
        ]);
    }

    /**
     * @return Schedule|null with its audit log (changes and their changer) loaded
     */
    public function findForReport(int $reportId): ?Schedule
    {
        return Schedule::query()
            ->with('changes.changer:id,name')
            ->where('report_id', $reportId)
            ->first();
    }

    public function lockForReport(int $reportId): ?Schedule
    {
        return Schedule::query()->where('report_id', $reportId)->lockForUpdate()->first();
    }

    /**
     * Moves the dates and appends one audit entry with the old and new values.
     */
    public function adjust(Schedule $schedule, string $startDate, string $targetEndDate, string $reason, int $changerId): void
    {
        ScheduleChange::query()->create([
            'schedule_id' => $schedule->getKey(),
            'old_start_date' => $schedule->start_date->toDateString(),
            'old_target_end_date' => $schedule->target_end_date->toDateString(),
            'new_start_date' => $startDate,
            'new_target_end_date' => $targetEndDate,
            'reason' => $reason,
            'changed_by' => $changerId,
        ]);

        $schedule->forceFill(['start_date' => $startDate, 'target_end_date' => $targetEndDate])->save();
    }

    /**
     * @param  string  $date  YYYY-MM-DD; schedules with an earlier target end are left out
     * @return LengthAwarePaginator<int, Report> with photos, tags and reporter loaded
     */
    public function paginateReportsDueFrom(string $date, int $perPage): LengthAwarePaginator
    {
        return Schedule::query()
            ->with(['report.photos', 'report.tags', 'report.reporter:id,name'])
            ->whereDate('target_end_date', '>=', $date)
            ->orderBy('start_date')
            ->orderBy('id')
            ->paginate($perPage)
            ->withQueryString()
            ->through(fn (Schedule $schedule): Report => $schedule->report);
    }

    /**
     * @param  list<int>  $reportIds
     * @return Collection<int, Schedule>
     */
    public function forReports(array $reportIds): Collection
    {
        return $reportIds === [] ? new Collection : Schedule::query()->whereIn('report_id', $reportIds)->get();
    }
}
