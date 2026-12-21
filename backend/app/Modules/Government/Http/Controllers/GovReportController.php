<?php

namespace App\Modules\Government\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Government\Http\Requests\GovReportListRequest;
use App\Modules\Government\Http\Resources\GovReportListItemResource;
use App\Modules\Government\Http\Resources\GovReportResource;
use App\Modules\Government\Services\GovReportService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class GovReportController extends Controller
{
    public function __construct(private readonly GovReportService $reports) {}

    /**
     * GET /api/v1/gov/reports
     */
    public function index(GovReportListRequest $request): AnonymousResourceCollection
    {
        return GovReportListItemResource::collection($this->reports->list($request->status(), $request->perPage(), $request->search()));
    }

    /**
     * GET /api/v1/gov/reports/{id}
     */
    public function show(int $id): GovReportResource
    {
        return new GovReportResource($this->reports->detail($id));
    }
}
