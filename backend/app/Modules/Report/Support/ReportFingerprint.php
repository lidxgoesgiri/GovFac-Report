<?php

namespace App\Modules\Report\Support;

/**
 * Hash of what the reporter typed, ignoring case and spacing. We store it when a report is sent
 * because the AI may tidy up the title and description afterwards.
 */
final class ReportFingerprint
{
    public static function of(string $title, string $description): string
    {
        return hash('sha256', self::normalize($title)."\n".self::normalize($description));
    }

    private static function normalize(string $text): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $text)));
    }
}
