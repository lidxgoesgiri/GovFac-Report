<?php

namespace App\Modules\Verification\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Verification\Http\Resources\AdminReportResource;
use App\Modules\Verification\Services\ReportForwardingService;
use Illuminate\Http\Request;

class ForwardReportController extends Controller
{
    public function __construct(private readonly ReportForwardingService $forwarding) {}

    /**
     * POST /api/v1/admin/reports/{id}/forward
     */
    public function __invoke(Request $request, int $id): AdminReportResource
    {
        return new AdminReportResource($this->forwarding->forward($request->user(), $id));
    }
}
