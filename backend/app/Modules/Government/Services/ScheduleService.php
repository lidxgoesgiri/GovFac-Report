<?php

namespace App\Modules\Government\Services;

use App\Modules\Auth\Models\User;
use App\Modules\Government\Events\ScheduleAdjusted;
use App\Modules\Government\Models\Schedule;
use App\Modules\Government\Repositories\ScheduleRepository;
use App\Modules\Report\Contracts\ReportReview;
use App\Modules\Report\Contracts\ReportStatusService;
use App\Modules\Report\Models\Report;
use App\Modules\Shared\Enums\ReportStatus;
use App\Modules\Shared\Exceptions\InvalidStatusTransition;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ScheduleService
{
    public function __construct(
        private readonly GovReportService $reports,
        private readonly ReportReview $anyReport,
        private readonly ScheduleRepository $schedules,
        private readonly ReportStatusService $statuses,
    ) {}

    /**
     * Sets the work schedule of an approved report, which moves it to `scheduled`.
     * A report has one schedule: once scheduled the status no longer allows it, so a
     * second attempt answers 409.
     *
     * @throws ModelNotFoundException
     * @throws InvalidStatusTransition when the report is not `gov_approved`
     */
    public function create(User $government, int $reportId, string $startDate, string $targetEndDate, string $executorName, ?string $note): GovReportDetail
    {
        $report = $this->reports->findVisibleOrFail($reportId);

        if ($report->status !== ReportStatus::GovApproved) {
            throw new InvalidStatusTransition(
                $report->status,
                ReportStatus::Scheduled,
                sprintf('Jadwal hanya bisa dibuat untuk laporan berstatus gov_approved, bukan %s.', $report->status->value),
            );
        }

        DB::transaction(function () use ($government, $report, $startDate, $targetEndDate, $executorName, $note): void {
            $this->statuses->transition($report, ReportStatus::Scheduled, $government);
            $this->schedules->create($report->getKey(), $government->getKey(), $startDate, $targetEndDate, $executorName, $note);
        });

        return $this->reports->detail($reportId);
    }

    /**
     * Moves the dates of an existing schedule with a mandatory reason; every change is logged
     * with the old and new values. The status stays `scheduled`, and there is no way to delete.
     *
     * A start date already in the past may stay as it is (work may have started), but a new
     * start date may not be in the past.
     *
     * @throws ModelNotFoundException
     * @throws InvalidStatusTransition when the report has no schedule yet
     * @throws ValidationException when the dates do not change or the new start is in the past
     */
    public function adjust(User $government, int $reportId, string $startDate, string $targetEndDate, string $reason, string $today): GovReportDetail
    {
        $report = $this->reports->findVisibleOrFail($reportId);

        DB::transaction(function () use ($government, $report, $startDate, $targetEndDate, $reason, $today): void {
            $schedule = $this->schedules->lockForReport($report->getKey())
                ?? throw new InvalidStatusTransition(
                    $report->status,
                    null,
                    sprintf('Jadwal hanya bisa diubah pada laporan yang sudah dijadwalkan, bukan %s.', $report->status->value),
                );

            $startChanged = $schedule->start_date->toDateString() !== $startDate;

            if (! $startChanged && $schedule->target_end_date->toDateString() === $targetEndDate) {
                throw ValidationException::withMessages(['start_date' => 'Tanggal baru sama dengan jadwal saat ini.']);
            }

            if ($startChanged && $startDate < $today) {
                throw ValidationException::withMessages(['start_date' => 'Tanggal mulai baru tidak boleh di masa lalu.']);
            }

            $this->schedules->adjust($schedule, $startDate, $targetEndDate, $reason, $government->getKey());
        });

        ScheduleAdjusted::dispatch($report, $startDate, $targetEndDate, $reason);

        return $this->reports->detail($reportId);
    }

    /**
     * Any report regardless of status, for the caller to authorize with the report policy.
     *
     * @throws ModelNotFoundException
     */
    public function findReportOrFail(int $reportId): Report
    {
        return $this->anyReport->findDetail($reportId)
            ?? throw (new ModelNotFoundException)->setModel(Report::class, [$reportId]);
    }

    public function scheduleFor(Report $report): ?Schedule
    {
        return $this->schedules->findForReport($report->getKey());
    }
}
