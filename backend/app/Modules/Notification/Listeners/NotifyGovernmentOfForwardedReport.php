<?php

namespace App\Modules\Notification\Listeners;

use App\Modules\Notification\Services\GovernmentFlowNotificationService;
use App\Modules\Report\Events\ReportStatusChanged;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Queued, so notifying every government account never slows down the admin's request.
 */
class NotifyGovernmentOfForwardedReport implements ShouldQueue
{
    public function __construct(private readonly GovernmentFlowNotificationService $notifications) {}

    public function handle(ReportStatusChanged $event): void
    {
        $this->notifications->notifyGovernmentOfForwardedReport($event);
    }
}
