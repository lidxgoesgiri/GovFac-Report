<?php

namespace App\Modules\AiValidation\Support;

/**
 * Finds the marks that image generators leave inside a file. They survive when the image is shared as a file,
 * even without a visible watermark, but not when it is screenshotted or re-encoded by a chat app.
 */
final class AiImageMetadata
{
    /**
     * The IPTC value is written by OpenAI, Google, Adobe, Microsoft and Midjourney, as XMP or inside a C2PA manifest.
     * A photo that was only retouched carries `compositeWithTrainedAlgorithmicMedia`, which does not match.
     *
     * @var list<string>
     */
    private const MARKS = [
        'digitalsourcetype/trainedAlgorithmicMedia',
        'Made with Google AI',
    ];

    /** Stable Diffusion tools write their settings at the start of the file. */
    private const SETTINGS_BYTES = 65_536;

    public static function marksAsGenerated(string $bytes): bool
    {
        foreach (self::MARKS as $mark) {
            if (str_contains($bytes, $mark)) {
                return true;
            }
        }

        // EXIF comments can be UTF-16, so we drop the null bytes before looking.
        $head = str_replace("\0", '', substr($bytes, 0, self::SETTINGS_BYTES));

        return preg_match('/Steps: \d+, Sampler: |tEXt(?:prompt|workflow)\{"/', $head) === 1;
    }
}
