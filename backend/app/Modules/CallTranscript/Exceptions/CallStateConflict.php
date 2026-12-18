<?php

namespace App\Modules\CallTranscript\Exceptions;

use App\Modules\CallTranscript\Enums\CallStatus;
use Illuminate\Contracts\Debug\ShouldntReport;
use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * Thrown when an action does not fit the call's current status, such as deleting a call that is
 * being processed or retrying one that did not fail. Rendered as 409.
 */
class CallStateConflict extends RuntimeException implements ShouldntReport
{
    public function __construct(
        public readonly CallStatus $current,
        string $message,
        public readonly string $errorCode = 'invalid_call_status',
    ) {
        parent::__construct($message);
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'code' => $this->errorCode,
            'current_status' => $this->current->value,
        ], 409);
    }
}
