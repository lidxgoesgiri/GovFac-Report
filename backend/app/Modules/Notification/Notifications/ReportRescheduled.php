<?php

namespace App\Modules\Notification\Notifications;

use Illuminate\Notifications\Notification;

/**
 * Tells the reporter when the government moves the repair dates, and why.
 */
class ReportRescheduled extends Notification
{
    public function __construct(
        public readonly int $reportId,
        public readonly ?string $reportCode,
        public readonly string $reportTitle,
        public readonly string $startDate,
        public readonly string $targetEndDate,
        public readonly string $reason,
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
        return 'report_rescheduled';
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $label = $this->reportCode ?? "#{$this->reportId}";

        return [
            'title' => 'Jadwal perbaikan berubah',
            'message' => "Perbaikan untuk laporan {$label} \"{$this->reportTitle}\" sekarang dijadwalkan mulai {$this->startDate} dan ditargetkan selesai {$this->targetEndDate}. Alasan: {$this->reason}",
            'report_id' => $this->reportId,
            'report_code' => $this->reportCode,
            'schedule' => ['start_date' => $this->startDate, 'target_end_date' => $this->targetEndDate],
            'reason' => $this->reason,
        ];
    }
}
