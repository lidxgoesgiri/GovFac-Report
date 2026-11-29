<?php

namespace App\Modules\Government\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Government\Http\Requests\AdjustScheduleRequest;
use App\Modules\Government\Http\Requests\CreateScheduleRequest;
use App\Modules\Government\Http\Resources\GovReportResource;
use App\Modules\Government\Services\ScheduleService;
use Illuminate\Http\JsonResponse;

class GovScheduleController extends Controller
{
    public function __construct(private readonly ScheduleService $schedules) {}

    /**
     * POST /api/v1/gov/reports/{id}/schedule
     */
    public function store(CreateScheduleRequest $request, int $id): JsonResponse
    {
        $detail = $this->schedules->create(
            $request->user(),
            $id,
            $request->startDate(),
            $request->targetEndDate(),
            $request->executorName(),
            $request->note(),
        );

        return (new GovReportResource($detail))->response()->setStatusCode(201);
    }

    /**
     * PATCH /api/v1/gov/reports/{id}/schedule
     */
    public function update(AdjustScheduleRequest $request, int $id): GovReportResource
    {
        return new GovReportResource($this->schedules->adjust(
            $request->user(),
            $id,
            $request->startDate(),
            $request->targetEndDate(),
            $request->reason(),
            $request->today(),
        ));
    }
}
