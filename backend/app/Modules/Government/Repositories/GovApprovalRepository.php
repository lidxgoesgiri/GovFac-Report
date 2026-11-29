<?php

namespace App\Modules\Government\Repositories;

use App\Modules\Government\Models\GovApproval;
use Carbon\CarbonInterface;

class GovApprovalRepository
{
    public function create(int $reportId, int $signerId, string $signerName, string $signerTitle, string $signaturePath, CarbonInterface $signedAt): GovApproval
    {
        return GovApproval::query()->create([
            'report_id' => $reportId,
            'signer_id' => $signerId,
            'signer_name' => $signerName,
            'signer_title' => $signerTitle,
            'signature_path' => $signaturePath,
            'signed_at' => $signedAt,
        ]);
    }

    public function attachDocument(GovApproval $approval, string $documentPath, string $documentHash): void
    {
        $approval->forceFill(['document_path' => $documentPath, 'document_hash' => $documentHash])->save();
    }

    public function findForReport(int $reportId): ?GovApproval
    {
        return GovApproval::query()->where('report_id', $reportId)->first();
    }
}
