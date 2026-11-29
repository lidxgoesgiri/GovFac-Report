<?php

namespace App\Modules\Verification\Services;

use App\Modules\Auth\Models\User;
use App\Modules\Report\Contracts\ReportReview;
use App\Modules\Report\Contracts\ReportStatusService;
use App\Modules\Report\Models\Report;
use App\Modules\Shared\Enums\ReportStatus;
use App\Modules\Shared\Exceptions\InvalidStatusTransition;
use Illuminate\Database\Eloquent\ModelNotFoundException;

class ReportForwardingService
{
    public function __construct(
        private readonly ReportReview $reports,
        private readonly ReportStatusService $statuses,
        private readonly ReportReviewService $reviews,
    ) {}

    /**
     * Hands an approved report to the government. Only `approved -> forwarded` is a valid
     * transition, so forwarding twice or forwarding an unapproved report answers 409.
     *
     * @throws ModelNotFoundException
     * @throws InvalidStatusTransition
     */
    public function forward(User $admin, int $reportId): ReviewedReport
    {
        $report = $this->reports->findDetail($reportId)
            ?? throw (new ModelNotFoundException)->setModel(Report::class, [$reportId]);

        if ($report->status !== ReportStatus::Approved) {
            throw new InvalidStatusTransition(
                $report->status,
                ReportStatus::Forwarded,
                sprintf('Hanya laporan berstatus approved yang bisa diteruskan ke pemerintah, bukan %s.', $report->status->value),
            );
        }

        $this->statuses->transition($report, ReportStatus::Forwarded, $admin);

        return $this->reviews->detail($reportId);
    }
}
