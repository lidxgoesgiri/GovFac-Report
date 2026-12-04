<?php

namespace App\Modules\CallTranscript\Exceptions;

use Illuminate\Contracts\Debug\ShouldntReport;
use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * Google Drive lets only a file's owner delete it from My Drive. The service account is an editor
 * of the folder, not the owner of the recordings, unless the folder lives in a shared drive.
 * Rendered as 409 so the owner can delete the file in Drive and try again.
 */
class DriveDeleteRefused extends RuntimeException implements ShouldntReport
{
    public function __construct(public readonly string $fileId)
    {
        parent::__construct('Google Drive menolak menghapus rekaman karena service account bukan pemilik file. Hapus file itu di Drive, lalu ulangi.');
    }

    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage(), 'code' => 'drive_delete_refused'], 409);
    }
}
