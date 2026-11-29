<?php

namespace App\Modules\Notification\Listeners;

use App\Modules\Notification\Services\GovernmentFlowNotificationService;
use App\Modules\Report\Events\ReportStatusChanged;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Queued, so a failing notification never rolls back the schedule.
 */
class NotifyReporterOfSchedule implements ShouldQueue
{
    public function __construct(private readonly GovernmentFlowNotificationService $notifications) {}

    public function handle(ReportStatusChanged $event): void
    {
        $this->notifications->notifyReporterOfSchedule($event);
    }
}
