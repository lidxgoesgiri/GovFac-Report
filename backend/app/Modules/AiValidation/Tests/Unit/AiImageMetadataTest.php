<?php

namespace App\Modules\AiValidation\Tests\Unit;

use App\Modules\AiValidation\Support\AiImageMetadata;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class AiImageMetadataTest extends TestCase
{
    /**
     * @return array<string, array{0: string, 1: bool}>
     */
    public static function files(): array
    {
        $settings = 'Steps: 28, Sampler: DPM++ 2M, CFG scale: 7';

        return [
            'IPTC or C2PA source type' => ['..http://cv.iptc.org/newscodes/digitalsourcetype/trainedAlgorithmicMedia..', true],
            'Google AI credit' => ['<photoshop:Credit>Made with Google AI</photoshop:Credit>', true],
            'Stable Diffusion PNG' => ["\x89PNG..tEXtparameters\0jalan rusak\n".$settings, true],
            'Stable Diffusion UTF-16 EXIF' => ['UNICODE'."\0".implode("\0", str_split($settings)), true],
            'ComfyUI PNG' => ["\x89PNG..tEXtprompt\0{\"3\": {\"class_type\": \"KSampler\"}}", true],
            'phone photo retouched with AI' => ['..digitalsourcetype/compositeWithTrainedAlgorithmicMedia..', false],
            'phone camera with AI in its name' => ['Exif..Model: Redmi 9 AI Quad Camera..', false],
            'empty file' => ['', false],
        ];
    }

    #[DataProvider('files')]
    public function test_it_recognises_files_made_by_image_generators(string $bytes, bool $generated): void
    {
        $this->assertSame($generated, AiImageMetadata::marksAsGenerated($bytes));
    }
}
