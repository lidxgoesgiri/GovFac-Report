<?php

namespace App\Modules\Government\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Government\Http\Requests\GovQueueRequest;
use App\Modules\Government\Http\Resources\GovReportListItemResource;
use App\Modules\Government\Services\GovReportService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class GovQueueController extends Controller
{
    public function __construct(private readonly GovReportService $reports) {}

    /**
     * GET /api/v1/gov/reports/queue
     */
    public function __invoke(GovQueueRequest $request): AnonymousResourceCollection
    {
        return GovReportListItemResource::collection($this->reports->queue($request->perPage(), $request->search()));
    }
}
