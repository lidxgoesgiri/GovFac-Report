<?php

namespace App\Modules\CallTranscript\Events;

use App\Modules\CallTranscript\Models\Call;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Dispatched when a hotline call recording finishes transcription and analysis.
 */
class CallProcessed
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(public readonly Call $call) {}
}
