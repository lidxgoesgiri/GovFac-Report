<?php

namespace App\Modules\Government\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Government\Http\Requests\ApproveGovReportRequest;
use App\Modules\Government\Http\Resources\GovReportResource;
use App\Modules\Government\Services\GovApprovalService;

class GovApprovalController extends Controller
{
    public function __construct(private readonly GovApprovalService $approvals) {}

    /**
     * POST /api/v1/gov/reports/{id}/approve
     */
    public function __invoke(ApproveGovReportRequest $request, int $id): GovReportResource
    {
        return new GovReportResource($this->approvals->approve(
            $request->user(),
            $id,
            $request->signature(),
            $request->signerName(),
            $request->signerTitle(),
        ));
    }
}
