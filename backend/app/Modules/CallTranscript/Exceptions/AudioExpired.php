<?php

namespace App\Modules\CallTranscript\Exceptions;

use Illuminate\Contracts\Debug\ShouldntReport;
use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * The recording was deleted after the audio retention period; the transcript stays. Rendered as 410.
 */
class AudioExpired extends RuntimeException implements ShouldntReport
{
    public function __construct()
    {
        parent::__construct('Audio sudah dihapus sesuai masa simpan.');
    }

    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage(), 'code' => 'audio_expired'], 410);
    }
}
