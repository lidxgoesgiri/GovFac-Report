<?php

namespace App\Modules\Government\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Government\Http\Resources\ScheduleResource;
use App\Modules\Government\Services\ScheduleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class ReportScheduleController extends Controller
{
    public function __construct(private readonly ScheduleService $schedules) {}

    /**
     * GET /api/v1/reports/{id}/schedule
     *
     * Same access as the report detail; `data` is null while the report has no schedule.
     */
    public function __invoke(int $id): JsonResponse|ScheduleResource
    {
        $report = $this->schedules->findReportOrFail($id);

        Gate::authorize('view', $report);

        $schedule = $this->schedules->scheduleFor($report);

        return $schedule === null ? response()->json(['data' => null]) : new ScheduleResource($schedule);
    }
}
