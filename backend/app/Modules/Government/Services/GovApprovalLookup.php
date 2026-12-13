<?php

namespace App\Modules\Government\Services;

use App\Modules\Government\Repositories\GovApprovalRepository;
use App\Modules\Report\Contracts\ReportApproval;
use App\Modules\Report\Contracts\ReportApprovalLookup;

class GovApprovalLookup implements ReportApprovalLookup
{
    public function __construct(private readonly GovApprovalRepository $approvals) {}

    public function approvalFor(int $reportId): ?ReportApproval
    {
        $approval = $this->approvals->findForReport($reportId);

        return $approval === null ? null : new ReportApproval(
            signerName: $approval->signer_name,
            signerTitle: $approval->signer_title,
            signedAt: $approval->signed_at,
            signaturePath: $approval->signature_path,
            documentPath: $approval->document_path,
        );
    }
}
