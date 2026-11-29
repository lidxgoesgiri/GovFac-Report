<?php

namespace App\Modules\Government\Repositories;

use App\Modules\Government\Models\Schedule;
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

    public function findForReport(int $reportId): ?Schedule
    {
        return Schedule::query()->where('report_id', $reportId)->first();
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
