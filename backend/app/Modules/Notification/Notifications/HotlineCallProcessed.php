<?php

namespace App\Modules\Notification\Notifications;

use Illuminate\Notifications\Notification;

/**
 * Tells an admin that a hotline call recording finished transcription and analysis.
 */
class HotlineCallProcessed extends Notification
{
    public function __construct(
        public readonly int $callId,
        public readonly ?string $suggestedTitle,
        public readonly ?string $category,
        public readonly ?string $maskedPhoneNumber,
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
        return 'hotline_call_processed';
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $label = $this->suggestedTitle ?? $this->maskedPhoneNumber ?? "Panggilan #{$this->callId}";

        return [
            'title' => 'Panggilan hotline baru selesai diproses',
            'message' => "Transkrip panggilan hotline \"{$label}\" siap ditinjau admin.",
            'call_id' => $this->callId,
            'suggested_title' => $this->suggestedTitle,
            'category' => $this->category,
            'masked_phone_number' => $this->maskedPhoneNumber,
        ];
    }
}
