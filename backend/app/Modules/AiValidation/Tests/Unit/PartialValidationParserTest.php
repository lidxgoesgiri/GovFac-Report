<?php

namespace App\Modules\AiValidation\Tests\Unit;

use App\Modules\AiValidation\Support\PartialValidationParser;
use PHPUnit\Framework\TestCase;

class PartialValidationParserTest extends TestCase
{
    public function test_extracts_closed_scalar_fields_and_streaming_reasons_incrementally(): void
    {
        $chunk1 = '{"verdict":"pa';
        $this->assertSame([
            'verdict' => null,
            'criticality' => null,
            'score' => null,
            'reasons' => [],
        ], PartialValidationParser::parse($chunk1));

        $chunk2 = '{"verdict":"pass","score":0.95,"criticality":"high","reasons":["Foto menunjukkan \"lubang\"\\';
        $this->assertSame([
            'verdict' => 'pass',
            'criticality' => 'high',
            'score' => 0.95,
            'reasons' => ['Foto menunjukkan "lubang"'],
        ], PartialValidationParser::parse($chunk2));

        $chunk3 = '{"verdict":"pass","score":0.95,"criticality":"high","reasons":["Foto menunjukkan jalan rusak.","Kerusakan terli';
        $this->assertSame([
            'verdict' => 'pass',
            'criticality' => 'high',
            'score' => 0.95,
            'reasons' => ['Foto menunjukkan jalan rusak.', 'Kerusakan terli'],
        ], PartialValidationParser::parse($chunk3));
    }

    public function test_handles_truncated_unicode_escape_without_emitting_garbage(): void
    {
        $buffer = '{"verdict":"flag","score":0.7,"criticality":"medium","reasons":["Bayangan tiang tidak konsisten\\u00';

        $parsed = PartialValidationParser::parse($buffer);

        $this->assertSame('flag', $parsed['verdict']);
        $this->assertSame(['Bayangan tiang tidak konsisten'], $parsed['reasons']);
    }
}
