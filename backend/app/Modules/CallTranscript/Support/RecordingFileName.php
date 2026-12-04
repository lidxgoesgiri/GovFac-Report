<?php

namespace App\Modules\CallTranscript\Support;

use Carbon\CarbonImmutable;

/**
 * Reads call details from a recording's file name, such as "2026-11-29_19-30_+6281234567890.m4a",
 * the format Cube ACR is set up to write (see README). Parts that cannot be read stay null.
 */
final class RecordingFileName
{
    /**
     * Recordings are named in the phone's local time.
     */
    public const TIMEZONE = 'Asia/Jakarta';

    /**
     * @return array{called_at: CarbonImmutable|null, phone_number: string|null, contact_name: string|null}
     */
    public static function parse(string $fileName): array
    {
        $rest = pathinfo($fileName, PATHINFO_FILENAME);

        $calledAt = null;
        // Year 20xx with valid month, day, hour and minute ranges, so a phone number is never read as a date.
        $timePattern = '/(?<!\d)(20\d{2})-?(0[1-9]|1[0-2])-?(0[1-9]|[12]\d|3[01])[ _T-]?([01]\d|2[0-3])[-:.]?([0-5]\d)(?:[-:.]?([0-5]\d))?(?!\d)/';
        if (preg_match($timePattern, $rest, $time)) {
            $calledAt = self::time($time);
            $rest = str_replace($time[0], ' ', $rest);
        }

        $phoneNumber = null;
        if (preg_match('/\+?\d[\d -]{5,}\d/', $rest, $phone)) {
            $phoneNumber = str_replace([' ', '-'], '', $phone[0]);
            $rest = str_replace($phone[0], ' ', $rest);
        }

        // Whatever text is left, e.g. "Budi" from "Call@Budi(+62812...)_20261129193000", is the contact.
        // A name we cannot read at all is not taken as a contact: the label falls back to the file name.
        $contact = trim((string) preg_replace(['/^\s*call\b/i', '/[_()@]+/', '/\s+/'], ['', ' ', ' '], $rest));
        $recognised = $calledAt !== null || $phoneNumber !== null;

        return [
            'called_at' => $calledAt,
            'phone_number' => $phoneNumber,
            'contact_name' => $recognised && preg_match('/\pL/u', $contact) ? $contact : null,
        ];
    }

    /**
     * @param  array<int, string>  $parts  year, month, day, hour, minute and optional second
     */
    private static function time(array $parts): ?CarbonImmutable
    {
        [, $year, $month, $day, $hour, $minute] = array_map('intval', $parts);
        $second = (int) ($parts[6] ?? 0);

        if (! checkdate($month, $day, $year) || $hour > 23 || $minute > 59 || $second > 59) {
            return null;
        }

        return CarbonImmutable::create($year, $month, $day, $hour, $minute, $second, self::TIMEZONE)->utc();
    }
}
