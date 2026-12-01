<?php

namespace App\Services\Google;

use RuntimeException;

/**
 * Google Drive lets only a file's owner delete it from My Drive. The service account is an editor
 * of the folder, not the owner of the recordings, unless the folder lives in a shared drive.
 */
class DriveDeleteRefused extends RuntimeException
{
    public function __construct(public readonly string $fileId)
    {
        parent::__construct('Google Drive menolak menghapus rekaman: service account bukan pemilik file.');
    }
}
