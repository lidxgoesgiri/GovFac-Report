<?php

namespace App\Modules\Government\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Government\Http\Requests\GovScheduleListRequest;
use App\Modules\Government\Http\Resources\GovReportListItemResource;
use App\Modules\Government\Http\Resources\ScheduleAuditResource;
use App\Modules\Government\Services\ScheduleOverviewService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class GovScheduleListController extends Controller
{
    public function __construct(private readonly ScheduleOverviewService $schedules) {}

    /**
     * GET /api/v1/gov/schedules
     */
    public function index(GovScheduleListRequest $request): AnonymousResourceCollection
    {
        return GovReportListItemResource::collection($this->schedules->current($request->today(), $request->perPage()));
    }

    /**
     * GET /api/v1/gov/audit-log
     */
    public function auditLog(GovScheduleListRequest $request): AnonymousResourceCollection
    {
        return ScheduleAuditResource::collection($this->schedules->auditLog($request->perPage()));
    }
}
