<?php

namespace App\Modules\Report\Tests\Feature;

use App\Modules\Report\Contracts\ReportContentReviser;
use App\Modules\Report\Models\Report;
use App\Modules\Report\Models\Tag;
use App\Modules\Shared\Enums\ReportStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportContentReviserTest extends TestCase
{
    use RefreshDatabase;

    public function test_revises_title_description_and_normalized_tags_without_changing_revision(): void
    {
        $oldTag = Tag::query()->create(['name' => 'jlnrusak']);
        $report = Report::factory()->status(ReportStatus::AiValidation)->create([
            'title' => 'Jln brlubang dpn psr',
            'description' => 'lubngnya dalem bgt',
            'revision' => 1,
        ]);
        $report->tags()->sync([$oldTag->id]);

        $changed = app(ReportContentReviser::class)->reviseContent(
            $report,
            '  Jalan berlubang   di depan pasar  ',
            "Lubangnya cukup dalam dan berbahaya.\r\nMohon segera ditangani.",
            ['#Jalan-Rusak', 'wonokromo!', 'jalan_rusak', 'pasar wonokromo', 't4g_empat', 'tag_lima', 'tag_keenam_dibuang'],
        );

        $this->assertTrue($changed);

        $report->refresh()->load('tags');
        $this->assertSame('Jalan berlubang di depan pasar', $report->title);
        $this->assertSame("Lubangnya cukup dalam dan berbahaya.\nMohon segera ditangani.", $report->description);
        $this->assertSame(1, $report->revision);
        $this->assertSame(ReportStatus::AiValidation, $report->status);
        $this->assertEqualsCanonicalizing(
            ['jalan_rusak', 'wonokromo', 'pasar_wonokromo', 't4g_empat', 'tag_lima'],
            $report->tags->pluck('name')->values()->all(),
        );
    }

    public function test_keeps_existing_values_when_candidates_fail_sanitization_or_are_unchanged(): void
    {
        $tag = Tag::query()->create(['name' => 'drainase']);
        $report = Report::factory()->status(ReportStatus::AiValidation)->create([
            'title' => 'Saluran air tersumbat di Jalan Darmo',
            'description' => 'Air meluap ke badan jalan saat hujan deras.',
        ]);
        $report->tags()->sync([$tag->id]);

        $reviser = app(ReportContentReviser::class);

        $this->assertFalse($reviser->reviseContent(
            $report,
            'ab', // terlalu pendek (< 5 karakter)
            '   ', // kosong
            ['!!!', '###'], // semua tag tidak valid
        ));

        $this->assertFalse($reviser->reviseContent(
            $report,
            'Saluran air tersumbat di Jalan Darmo',
            'Air meluap ke badan jalan saat hujan deras.',
            ['drainase'],
        ));

        $report->refresh()->load('tags');
        $this->assertSame('Saluran air tersumbat di Jalan Darmo', $report->title);
        $this->assertSame('Air meluap ke badan jalan saat hujan deras.', $report->description);
        $this->assertSame(['drainase'], $report->tags->pluck('name')->values()->all());
    }
}
