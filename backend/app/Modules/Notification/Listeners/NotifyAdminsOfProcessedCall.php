<?php

namespace App\Modules\Notification\Listeners;

use App\Modules\CallTranscript\Events\CallProcessed;
use App\Modules\Notification\Services\NotificationService;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Queued, so notifying every admin never slows down the call transcription job.
 */
class NotifyAdminsOfProcessedCall implements ShouldQueue
{
    public function __construct(private readonly NotificationService $notifications) {}

    public function handle(CallProcessed $event): void
    {
        $this->notifications->notifyAdminsOfProcessedCall($event);
    }
}
