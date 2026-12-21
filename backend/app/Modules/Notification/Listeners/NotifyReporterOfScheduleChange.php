<?php

namespace App\Modules\Notification\Listeners;

use App\Modules\Government\Events\ScheduleAdjusted;
use App\Modules\Notification\Services\GovernmentFlowNotificationService;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Queued, so a failing notification never rolls back the new dates.
 */
class NotifyReporterOfScheduleChange implements ShouldQueue
{
    public function __construct(private readonly GovernmentFlowNotificationService $notifications) {}

    public function handle(ScheduleAdjusted $event): void
    {
        $this->notifications->notifyReporterOfScheduleChange($event);
    }
}
