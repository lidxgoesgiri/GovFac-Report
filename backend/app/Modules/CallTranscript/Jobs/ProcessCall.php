<?php

namespace App\Modules\CallTranscript\Jobs;

use App\Modules\CallTranscript\Services\CallProcessor;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Transcribes one recording. It runs on the redis-calls connection, whose retry_after (660 s) is
 * longer than the timeout below, so a job that is still running is never handed to a second
 * worker. The status claim in CallProcessor stops a second job for the same call from processing it.
 */
class ProcessCall implements ShouldQueue
{
    use Queueable;

    /**
     * The first attempt plus three retries.
     */
    public int $tries = 4;

    public int $timeout = 600;

    public function __construct(public readonly int $callId)
    {
        $this->onConnection(config('calls.queue_connection'));
        $this->onQueue('calls');
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [60, 300, 900];
    }

    public function handle(CallProcessor $processor): void
    {
        $processor->process($this->callId, isRetry: $this->attempts() > 1);
    }

    public function failed(?Throwable $exception): void
    {
        app(CallProcessor::class)->markFailed($this->callId, $exception?->getMessage());
    }
}
