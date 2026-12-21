<?php

namespace App\Modules\Government\Repositories;

use App\Modules\Government\Models\Schedule;
use App\Modules\Government\Models\ScheduleChange;
use App\Modules\Government\Services\ScheduleAuditEntry;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class ScheduleAuditRepository
{
    /**
     * Every schedule set and every change of dates, newest first.
     *
     * @return LengthAwarePaginator<int, ScheduleAuditEntry>
     */
    public function paginate(int $perPage): LengthAwarePaginator
    {
        // A schedule being set has no change row, so it gets change_id 0.
        $created = Schedule::query()->toBase()->selectRaw('id as schedule_id, 0 as change_id, created_at');
        $changed = ScheduleChange::query()->toBase()->selectRaw('schedule_id, id as change_id, created_at');

        $page = DB::query()
            ->fromSub($created->unionAll($changed), 'entries')
            ->orderByDesc('created_at')
            ->orderByDesc('change_id')
            ->orderByDesc('schedule_id')
            ->paginate($perPage)
            ->withQueryString();

        $schedules = Schedule::query()
            ->with(['report:id,code,title', 'creator:id,name', 'changes.changer:id,name'])
            ->findMany($page->getCollection()->pluck('schedule_id')->unique())
            ->keyBy('id');

        return $page->through(function (object $row) use ($schedules): ScheduleAuditEntry {
            $schedule = $schedules[$row->schedule_id];

            return new ScheduleAuditEntry($schedule, $schedule->changes->find($row->change_id));
        });
    }
}
