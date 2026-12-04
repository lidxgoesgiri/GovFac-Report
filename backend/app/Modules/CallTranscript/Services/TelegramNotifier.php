<?php

namespace App\Modules\CallTranscript\Services;

use App\Modules\CallTranscript\Models\Call;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Tells the owner on Telegram that a summary is ready. Telegram is not end-to-end encrypted, so the
 * message only points to the dashboard: summaries and transcripts never leave the app.
 */
class TelegramNotifier
{
    /**
     * Never throws: a failed message must not fail the processing of the call.
     */
    public function callReady(Call $call): void
    {
        $token = config('services.telegram.bot_token');
        $chatId = config('services.telegram.chat_id');

        if (blank($token) || blank($chatId)) {
            return;
        }

        try {
            Http::timeout(10)->post("https://api.telegram.org/bot{$token}/sendMessage", [
                'chat_id' => $chatId,
                'text' => "Rangkuman siap\n{$call->label()}\n".self::dashboardUrl($call),
                'disable_web_page_preview' => true,
            ])->throw();
        } catch (Throwable $exception) {
            // Only the status is logged: the exception message can contain the bot token from the URL.
            Log::warning('Notifikasi Telegram gagal dikirim.', [
                'call_id' => $call->id,
                'status' => $exception instanceof RequestException ? $exception->response->status() : null,
            ]);
        }
    }

    /**
     * The call's page in the React frontend.
     */
    public static function dashboardUrl(Call $call): string
    {
        return rtrim((string) config('app.frontend_url'), '/').'/calls/'.$call->id;
    }
}
