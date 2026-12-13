<?php

namespace App\Modules\Shared\Support;

use Illuminate\Support\Facades\Storage;

/**
 * URL of a stored file, such as a report photo or a signature, as API resources hand it out.
 */
final class FileUrl
{
    /**
     * A temporary URL valid for 15 minutes when the default disk supports one, otherwise its plain URL.
     */
    public static function for(string $path): string
    {
        $disk = Storage::disk(config('filesystems.default'));

        return $disk->providesTemporaryUrls()
            ? $disk->temporaryUrl($path, now()->addMinutes(15))
            : $disk->url($path);
    }
}
