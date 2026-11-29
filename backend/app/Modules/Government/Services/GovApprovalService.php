<?php

namespace App\Modules\Government\Services;

use App\Modules\Auth\Models\User;
use App\Modules\Government\Repositories\GovApprovalRepository;
use App\Modules\Report\Contracts\ReportPdfRenderer;
use App\Modules\Report\Contracts\ReportStatusService;
use App\Modules\Shared\Enums\ReportStatus;
use App\Modules\Shared\Exceptions\InvalidStatusTransition;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class GovApprovalService
{
    public function __construct(
        private readonly GovReportService $reports,
        private readonly GovApprovalRepository $approvals,
        private readonly ReportStatusService $statuses,
        private readonly ReportPdfRenderer $pdfs,
    ) {}

    /**
     * Approves a forwarded report with a signature. The PDF is rendered again with the
     * approval block, stored, and its SHA-256 saved, all in the transaction of the status
     * change; files written before a failure are removed again.
     *
     * @throws ModelNotFoundException
     * @throws InvalidStatusTransition when the report is not waiting for approval
     */
    public function approve(User $signer, int $reportId, UploadedFile $signature, string $signerName, string $signerTitle): GovReportDetail
    {
        $report = $this->reports->findVisibleOrFail($reportId);

        if ($report->status !== ReportStatus::Forwarded) {
            throw new InvalidStatusTransition(
                $report->status,
                ReportStatus::GovApproved,
                sprintf('Hanya laporan berstatus forwarded yang bisa disetujui, bukan %s.', $report->status->value),
            );
        }

        $disk = Storage::disk(config('filesystems.default'));
        $signaturePath = $signature->store('gov-signatures', ['disk' => config('filesystems.default')]);
        $documentPath = "gov-approvals/{$reportId}/".Str::uuid().'.pdf';

        try {
            DB::transaction(function () use ($signer, $report, $signerName, $signerTitle, $signaturePath, $documentPath, $disk): void {
                $this->statuses->transition($report, ReportStatus::GovApproved, $signer);

                $approval = $this->approvals->create($report->getKey(), $signer->getKey(), $signerName, $signerTitle, $signaturePath, now());

                $document = $this->pdfs->render($report);
                $disk->put($documentPath, $document);

                $this->approvals->attachDocument($approval, $documentPath, hash('sha256', $document));
            });
        } catch (Throwable $exception) {
            $disk->delete([$signaturePath, $documentPath]);

            throw $exception;
        }

        return $this->reports->detail($reportId);
    }
}
