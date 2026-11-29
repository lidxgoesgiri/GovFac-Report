<?php

namespace App\Modules\Notification\Notifications;

use App\Modules\Government\Contracts\ScheduleSummary;
use Illuminate\Notifications\Notification;

/**
 * Tells the reporter when the repair of their report is scheduled.
 */
class ReportScheduled extends Notification
{
    public function __construct(
        public readonly int $reportId,
        public readonly ?string $reportCode,
        public readonly string $reportTitle,
        public readonly ScheduleSummary $schedule,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function databaseType(object $notifiable): string
    {
        return 'report_scheduled';
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $label = $this->reportCode ?? "#{$this->reportId}";

        return [
            'title' => 'Perbaikan dijadwalkan',
            'message' => "Perbaikan untuk laporan {$label} \"{$this->reportTitle}\" dijadwalkan mulai {$this->schedule->startDate} dan ditargetkan selesai {$this->schedule->targetEndDate}.",
            'report_id' => $this->reportId,
            'report_code' => $this->reportCode,
            'schedule' => $this->schedule->toArray(),
        ];
    }
}
