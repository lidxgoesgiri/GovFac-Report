<?php

namespace App\Modules\CallTranscript\Tests\Unit;

use App\Modules\CallTranscript\Support\RecordingFileName;
use PHPUnit\Framework\TestCase;

class RecordingFileNameTest extends TestCase
{
    public function test_it_reads_date_time_and_number_from_the_configured_format(): void
    {
        $parsed = RecordingFileName::parse('2026-11-29_19-30_+6281234567890.m4a');

        // 19:30 in Jakarta (UTC+7).
        $this->assertSame('2026-11-29T12:30:00+00:00', $parsed['called_at']?->toIso8601String());
        $this->assertSame('+6281234567890', $parsed['phone_number']);
        $this->assertNull($parsed['contact_name']);
    }

    public function test_it_reads_a_contact_name_and_a_compact_timestamp(): void
    {
        $parsed = RecordingFileName::parse('Call@Budi Santoso(0812-3456-7890)_20261129193005.m4a');

        $this->assertSame('2026-11-29T12:30:05+00:00', $parsed['called_at']?->toIso8601String());
        $this->assertSame('081234567890', $parsed['phone_number']);
        $this->assertSame('Budi Santoso', $parsed['contact_name']);
    }

    public function test_a_name_it_cannot_read_leaves_every_field_empty(): void
    {
        $this->assertSame(
            ['called_at' => null, 'phone_number' => null, 'contact_name' => null],
            RecordingFileName::parse('rekaman baru.m4a'),
        );
    }

    public function test_an_impossible_date_is_not_used(): void
    {
        $parsed = RecordingFileName::parse('2026-02-30_19-30_+6281234567890.m4a');

        $this->assertNull($parsed['called_at']);
        $this->assertSame('+6281234567890', $parsed['phone_number']);
    }
}
