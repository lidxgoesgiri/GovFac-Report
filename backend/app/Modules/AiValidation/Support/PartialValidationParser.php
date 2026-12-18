<?php

namespace App\Modules\AiValidation\Support;

use App\Modules\AiValidation\Contracts\AiVerdict;
use App\Modules\Shared\Enums\Criticality;

/**
 * Incrementally extracts human-readable validation fields from an incomplete JSON buffer
 * streamed by Claude, so the frontend never shows raw JSON syntax or broken escape sequences.
 */
final class PartialValidationParser
{
    private const MAX_REASONS = 5;

    /**
     * @return array{
     *     verdict: string|null,
     *     criticality: string|null,
     *     score: float|null,
     *     reasons: list<string>,
     * }
     */
    public static function parse(string $buffer): array
    {
        $verdictRaw = self::extractClosedString($buffer, 'verdict');
        $verdict = $verdictRaw !== null ? AiVerdict::tryFrom($verdictRaw)?->value : null;

        $criticalityRaw = self::extractClosedString($buffer, 'criticality');
        $criticality = $criticalityRaw !== null ? Criticality::tryFrom($criticalityRaw)?->value : null;

        $score = self::extractClosedScore($buffer);
        $reasons = self::extractReasons($buffer);

        return [
            'verdict' => $verdict,
            'criticality' => $criticality,
            'score' => $score,
            'reasons' => $reasons,
        ];
    }

    private static function extractClosedString(string $buffer, string $key): ?string
    {
        $pattern = '/"'.preg_quote($key, '/').'"\s*:\s*"((?:[^"\\\\]|\\\\.)*)"/';

        if (preg_match($pattern, $buffer, $match) !== 1) {
            return null;
        }

        $decoded = json_decode('"'.$match[1].'"', true);

        return is_string($decoded) ? $decoded : null;
    }

    private static function extractClosedScore(string $buffer): ?float
    {
        if (preg_match('/"score"\s*:\s*(-?\d+(?:\.\d+)?)(?=\s*[,}])/', $buffer, $match) !== 1) {
            return null;
        }

        $value = (float) $match[1];

        return $value >= 0 && $value <= 1 ? $value : null;
    }

    /**
     * Reads every completed reason string plus the currently streaming string element.
     *
     * @return list<string>
     */
    private static function extractReasons(string $buffer): array
    {
        if (preg_match('/"reasons"\s*:\s*\[/', $buffer, $match, PREG_OFFSET_CAPTURE) !== 1) {
            return [];
        }

        $pos = $match[0][1] + strlen($match[0][0]);
        $len = strlen($buffer);
        $reasons = [];

        while ($pos < $len && count($reasons) < self::MAX_REASONS) {
            while ($pos < $len && in_array($buffer[$pos], [' ', "\t", "\n", "\r", ','], true)) {
                $pos++;
            }

            if ($pos >= $len || $buffer[$pos] === ']') {
                break;
            }

            if ($buffer[$pos] !== '"') {
                break;
            }

            $pos++; // Opening quote
            [$decoded, $pos, $closed] = self::readJsonString($buffer, $pos, $len);

            if ($decoded !== '') {
                $reasons[] = $decoded;
            }

            if (! $closed) {
                break;
            }
        }

        return $reasons;
    }

    /**
     * Decodes a JSON string starting right after its opening quote, stopping cleanly if truncated
     * mid-escape at the end of the current stream chunk.
     *
     * @return array{0: string, 1: int, 2: bool}
     */
    private static function readJsonString(string $buffer, int $pos, int $len): array
    {
        $out = '';

        while ($pos < $len) {
            $ch = $buffer[$pos];

            if ($ch === '"') {
                return [$out, $pos + 1, true];
            }

            if ($ch !== '\\') {
                $out .= $ch;
                $pos++;

                continue;
            }

            if ($pos + 1 >= $len) {
                return [$out, $len, false];
            }

            $next = $buffer[$pos + 1];

            if ($next === 'u') {
                if ($pos + 6 > $len) {
                    return [$out, $len, false];
                }

                $hex = substr($buffer, $pos + 2, 4);

                if (ctype_xdigit($hex)) {
                    $decoded = json_decode('"\\u'.$hex.'"', true);
                    if (is_string($decoded)) {
                        $out .= $decoded;
                    }
                }

                $pos += 6;

                continue;
            }

            $out .= match ($next) {
                '"' => '"',
                '\\' => '\\',
                '/' => '/',
                'n' => "\n",
                'r' => "\r",
                't' => "\t",
                'b' => "\x08",
                'f' => "\x0C",
                default => $next,
            };

            $pos += 2;
        }

        return [$out, $len, false];
    }
}
