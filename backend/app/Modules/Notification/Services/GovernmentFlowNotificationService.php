<?php

namespace App\Modules\Notification\Services;

use App\Modules\Auth\Contracts\UserDirectory;
use App\Modules\Notification\Notifications\ReportForwardedToGovernment;
use App\Modules\Report\Events\ReportStatusChanged;
use App\Modules\Shared\Enums\ReportStatus;
use App\Modules\Shared\Enums\UserRole;
use Illuminate\Support\Facades\Notification;

/**
 * Notifications for the part of the flow after the admin: forwarding and scheduling.
 */
class GovernmentFlowNotificationService
{
    public function __construct(private readonly UserDirectory $users) {}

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
}
