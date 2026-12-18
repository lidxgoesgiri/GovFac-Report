<?php

namespace App\Modules\CallTranscript\Support;

/**
 * Masks caller phone numbers for list responses, e.g. +6281234565678 -> +62812****5678.
 */
final class PhoneMasker
{
    public static function mask(?string $phone): ?string
    {
        if ($phone === null) {
            return null;
        }

        $trimmed = trim($phone);

        if ($trimmed === '') {
            return null;
        }

        $length = strlen($trimmed);

        if ($length <= 6) {
            return str_repeat('*', $length);
        }

        if (str_starts_with($trimmed, '+') && $length >= 10) {
            return substr($trimmed, 0, 6).'****'.substr($trimmed, -4);
        }

        if ($length >= 9) {
            return substr($trimmed, 0, 4).'****'.substr($trimmed, -4);
        }

        return substr($trimmed, 0, 3).'****'.substr($trimmed, -2);
    }
}
