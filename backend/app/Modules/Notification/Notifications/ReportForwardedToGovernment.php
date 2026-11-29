<?php

namespace App\Modules\Notification\Notifications;

use Illuminate\Notifications\Notification;

/**
 * Tells a government account that an admin forwarded a report for approval.
 */
class ReportForwardedToGovernment extends Notification
{
    public function __construct(
        public readonly int $reportId,
        public readonly ?string $reportCode,
        public readonly string $reportTitle,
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
        return 'report_forwarded';
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $label = $this->reportCode ?? "#{$this->reportId}";

        return [
            'title' => 'Laporan baru dari admin',
            'message' => "Laporan {$label} \"{$this->reportTitle}\" sudah diverifikasi admin dan menunggu persetujuan Anda.",
            'report_id' => $this->reportId,
            'report_code' => $this->reportCode,
        ];
    }
}
