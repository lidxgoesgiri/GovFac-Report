<?php

namespace App\Modules\CallTranscript\Support;

/**
 * Audio formats the poller picks up from Drive, and the MIME type Gemini is told for each.
 */
final class AudioFormat
{
    private const MIME_TYPES = [
        'm4a' => 'audio/mp4',
        'mp4' => 'audio/mp4',
        'aac' => 'audio/aac',
        'mp3' => 'audio/mpeg',
        'ogg' => 'audio/ogg',
        'opus' => 'audio/ogg',
        'wav' => 'audio/wav',
        'flac' => 'audio/flac',
    ];

    /**
     * Gemini cannot read AMR or 3GP; these are still listed so the owner sees why they failed.
     */
    private const UNSUPPORTED = ['amr', '3gp'];

    public static function isRecording(string $fileName): bool
    {
        $extension = self::extension($fileName);

        return isset(self::MIME_TYPES[$extension]) || in_array($extension, self::UNSUPPORTED, true);
    }

    /**
     * Null when Gemini cannot read the format.
     */
    public static function mimeType(string $fileName): ?string
    {
        return self::MIME_TYPES[self::extension($fileName)] ?? null;
    }

    public static function extension(string $fileName): string
    {
        return strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
    }
}
