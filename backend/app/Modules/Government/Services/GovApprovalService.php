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
use RuntimeException;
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
     * change. When that transaction rolls back, the files written for it are removed again;
     * a failure after the commit, such as a queued listener of ReportStatusChanged that
     * cannot reach Redis, keeps them, because the committed approval points at them.
     *
     * @throws ModelNotFoundException
     * @throws InvalidStatusTransition when the report is not waiting for approval
     * @throws RuntimeException when the signature or the signed PDF cannot be stored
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
        if ($signaturePath === false) {
            throw new RuntimeException('Tanda tangan tidak bisa disimpan.');
        }

        $documentPath = "gov-approvals/{$reportId}/".Str::uuid().'.pdf';

        DB::transaction(function () use ($signer, $report, $signerName, $signerTitle, $signaturePath, $documentPath, $disk): void {
            try {
                $this->statuses->transition($report, ReportStatus::GovApproved, $signer);

                $approval = $this->approvals->create($report->getKey(), $signer->getKey(), $signerName, $signerTitle, $signaturePath, now());

                $document = $this->pdfs->render($report);
                if (! $disk->put($documentPath, $document)) {
                    throw new RuntimeException('PDF bertanda tangan tidak bisa disimpan.');
                }

                $this->approvals->attachDocument($approval, $documentPath, hash('sha256', $document));
            } catch (Throwable $exception) {
                // Caught inside the transaction, so only a failure that rolls it back removes the files.
                $disk->delete([$signaturePath, $documentPath]);

                throw $exception;
            }
        });

        return $this->reports->detail($reportId);
    }
}
