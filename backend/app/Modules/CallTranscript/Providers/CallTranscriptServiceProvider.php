<?php

namespace App\Modules\CallTranscript\Providers;

use App\Modules\CallTranscript\Console\Commands\PollDriveInbox;
use App\Modules\CallTranscript\Console\Commands\PurgeExpiredCalls;
use App\Modules\Shared\Providers\ModuleServiceProvider;
use Illuminate\Console\Scheduling\Schedule;

/**
 * Personal call transcript dashboard (Sprint 6): recordings from a Drive folder are transcribed by
 * Gemini and shown only to the account whose email is OWNER_EMAIL.
 */
class CallTranscriptServiceProvider extends ModuleServiceProvider
{
    public function boot(): void
    {
        parent::boot();

        if (! $this->app->runningInConsole()) {
            return;
        }

        $this->commands([PollDriveInbox::class, PurgeExpiredCalls::class]);

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command(PollDriveInbox::class)->everyMinute()->withoutOverlapping();
            $schedule->command(PurgeExpiredCalls::class)->dailyAt('02:00')->timezone('Asia/Jakarta')->withoutOverlapping();
        });
    }
}
