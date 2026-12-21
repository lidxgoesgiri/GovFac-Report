<?php

namespace App\Modules\Notification\Services;

use App\Modules\Auth\Contracts\UserDirectory;
use App\Modules\Government\Contracts\ReportSchedules;
use App\Modules\Government\Events\ScheduleAdjusted;
use App\Modules\Notification\Notifications\ReportForwardedToGovernment;
use App\Modules\Notification\Notifications\ReportRescheduled;
use App\Modules\Notification\Notifications\ReportScheduled;
use App\Modules\Report\Events\ReportStatusChanged;
use App\Modules\Shared\Enums\ReportStatus;
use App\Modules\Shared\Enums\UserRole;
use Illuminate\Support\Facades\Notification;

/**
 * Notifications for the part of the flow after the admin: forwarding and scheduling.
 */
class GovernmentFlowNotificationService
{
    public function __construct(
        private readonly UserDirectory $users,
        private readonly ReportSchedules $schedules,
    ) {}

    /**
     * Every government account gets its own copy, so marking it read only affects that account.
     */
    public function notifyGovernmentOfForwardedReport(ReportStatusChanged $event): void
    {
        if ($event->toStatus !== ReportStatus::Forwarded) {
            return;
        }

        $report = $event->report;

        Notification::send($this->users->withRole(UserRole::Government), new ReportForwardedToGovernment(
            reportId: $report->getKey(),
            reportCode: $report->code,
            reportTitle: $report->title,
        ));
    }

    /**
     * The event fires after the transaction that also stored the schedule, so it is there to read.
     */
    public function notifyReporterOfSchedule(ReportStatusChanged $event): void
    {
        if ($event->toStatus !== ReportStatus::Scheduled) {
            return;
        }

        $report = $event->report;
        $schedule = $this->schedules->forReport($report->getKey());

        if ($schedule === null) {
            return;
        }

        $report->reporter?->notify(new ReportScheduled(
            reportId: $report->getKey(),
            reportCode: $report->code,
            reportTitle: $report->title,
            schedule: $schedule,
        ));
    }

    public function notifyReporterOfScheduleChange(ScheduleAdjusted $event): void
    {
        $report = $event->report;

        $report->reporter?->notify(new ReportRescheduled(
            reportId: $report->getKey(),
            reportCode: $report->code,
            reportTitle: $report->title,
            startDate: $event->startDate,
            targetEndDate: $event->targetEndDate,
            reason: $event->reason,
        ));
    }
}
