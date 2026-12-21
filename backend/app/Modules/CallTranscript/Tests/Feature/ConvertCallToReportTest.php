<?php

namespace App\Modules\CallTranscript\Tests\Feature;

use App\Modules\Auth\Models\User;
use App\Modules\CallTranscript\Enums\CallCategory;
use App\Modules\CallTranscript\Enums\CallStatus;
use App\Modules\CallTranscript\Models\Call;
use App\Modules\CallTranscript\Tests\CallTranscriptTestCase;
use App\Modules\Report\Events\ReportStatusChanged;
use App\Modules\Report\Events\ReportSubmitted;
use App\Modules\Report\Models\Report;
use App\Modules\Shared\Enums\ReportStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;

class ConvertCallToReportTest extends CallTranscriptTestCase
{
    use RefreshDatabase;

    public function test_admin_can_convert_done_call_using_gemini_defaults(): void
    {
        Event::fake([ReportSubmitted::class, ReportStatusChanged::class]);

        $admin = $this->signInAsAdmin();
        $phoneNumber = '+6281234569876';
        $call = Call::factory()->done()->create([
            'phone_number' => $phoneNumber,
            'suggested_title' => 'Jalan berlubang di depan pasar',
            'summary' => "- Penelepon melaporkan lubang besar di depan pasar.\n- Mengganggu kendaraan roda dua.",
            'category' => CallCategory::FacilityReport,
            'suggested_tags' => ['jalan-rusak', 'pasar'],
        ]);

        $response = $this->postJson("/api/v1/admin/calls/{$call->id}/report", ['location' => 'Depan Pasar Wonokromo'])
            ->assertCreated()
            ->assertJsonPath('data.location', 'Depan Pasar Wonokromo')
            ->assertJsonPath('data.latitude', null)
            ->assertJsonPath('data.title', 'Jalan berlubang di depan pasar')
            ->assertJsonPath('data.description', "- Penelepon melaporkan lubang besar di depan pasar.\n- Mengganggu kendaraan roda dua.")
            ->assertJsonPath('data.status', 'admin_review')
            ->assertJsonPath('data.photos', [])
            ->assertJsonPath('data.tags', ['jalan-rusak', 'pasar'])
            ->assertJsonPath('data.reporter.id', $admin->id)
            ->assertJsonPath('data.reporter.name', $admin->name)
            ->assertJsonPath('data.call_id', $call->id)
            ->assertJsonPath('data.converted_by', $admin->id);

        $reportId = $response->json('data.id');
        $report = Report::with(['tags', 'photos', 'statusHistories'])->findOrFail($reportId);

        $this->assertSame(ReportStatus::AdminReview, $report->status);
        $this->assertSame($admin->id, $report->reporter_id);
        $this->assertNotNull($report->code);
        $this->assertCount(0, $report->photos);
        $this->assertEqualsCanonicalizing(['jalan-rusak', 'pasar'], $report->tags->pluck('name')->all());

        // Riwayat status mencatat langsung null -> admin_review dengan sumber "hotline", tanpa ai_validation.
        $this->assertCount(1, $report->statusHistories);
        $history = $report->statusHistories->first();
        $this->assertNull($history->from_status);
        $this->assertSame(ReportStatus::AdminReview, $history->to_status);
        $this->assertSame($admin->id, $history->actor_id);
        $this->assertSame('hotline', $history->note);

        // Tidak memicu validasi AI (ReportSubmitted tidak dikirim).
        Event::assertNotDispatched(ReportSubmitted::class);
        Event::assertDispatched(ReportStatusChanged::class, fn (ReportStatusChanged $event): bool => $event->report->is($report)
            && $event->fromStatus === null
            && $event->toStatus === ReportStatus::AdminReview
            && $event->note === 'hotline');

        // Nomor penelepon tetap tersimpan di tabel calls dan tidak bocor ke laporan publik.
        $call->refresh();
        $this->assertSame($phoneNumber, $call->phone_number);
        $this->assertSame($report->id, $call->report_id);
        $this->assertSame($admin->id, $call->converted_by);
        $this->assertStringNotContainsString($phoneNumber, $report->title);
        $this->assertStringNotContainsString($phoneNumber, $report->description);
        $this->assertStringNotContainsString($phoneNumber, $response->getContent());

        // CallResource dan CallListItemResource mengembalikan report_id, converted_by, dan ringkasan relasi.
        $this->getJson("/api/v1/admin/calls/{$call->id}")
            ->assertOk()
            ->assertJsonPath('data.report_id', $report->id)
            ->assertJsonPath('data.converted_by', $admin->id)
            ->assertJsonPath('data.report.id', $report->id)
            ->assertJsonPath('data.report.code', $report->code)
            ->assertJsonPath('data.report.status', 'admin_review')
            ->assertJsonPath('data.converter.id', $admin->id)
            ->assertJsonPath('data.converter.name', $admin->name);

        $this->getJson('/api/v1/admin/calls')
            ->assertOk()
            ->assertJsonPath('data.0.report_id', $report->id)
            ->assertJsonPath('data.0.converted_by', $admin->id)
            ->assertJsonPath('data.0.report.id', $report->id)
            ->assertJsonPath('data.0.report.code', $report->code)
            ->assertJsonPath('data.0.converter.id', $admin->id);
    }

    public function test_admin_can_override_title_description_and_tags_when_converting(): void
    {
        Event::fake([ReportSubmitted::class]);

        $admin = $this->signInAsAdmin();
        $call = Call::factory()->done()->create([
            'suggested_title' => 'Judul saran Gemini',
            'summary' => 'Ringkasan awal Gemini',
            'suggested_tags' => ['lainnya'],
        ]);

        $this->postJson("/api/v1/admin/calls/{$call->id}/report", [
            'title' => 'Lampu PJU padam di Jl. Sudirman',
            'description' => 'Tiga tiang lampu penerangan jalan padam sejak dua hari lalu.',
            'tags' => ['#Lampu-Jalan', 'pju_rusak'],
            'latitude' => -7.2905,
            'longitude' => 112.7341,
        ])
            ->assertCreated()
            ->assertJsonPath('data.latitude', -7.2905)
            ->assertJsonPath('data.longitude', 112.7341)
            ->assertJsonPath('data.title', 'Lampu PJU padam di Jl. Sudirman')
            ->assertJsonPath('data.description', 'Tiga tiang lampu penerangan jalan padam sejak dua hari lalu.')
            ->assertJsonPath('data.tags', ['lampu-jalan', 'pju_rusak'])
            ->assertJsonPath('data.status', 'admin_review')
            ->assertJsonPath('data.converted_by', $admin->id);

        Event::assertNotDispatched(ReportSubmitted::class);
    }

    public function test_guests_citizens_and_government_cannot_convert_call(): void
    {
        $call = Call::factory()->done()->create();

        $this->postJson("/api/v1/admin/calls/{$call->id}/report")->assertUnauthorized();

        $this->actingAs(User::factory()->create(), 'api')
            ->postJson("/api/v1/admin/calls/{$call->id}/report")
            ->assertForbidden();

        $this->actingAs(User::factory()->government()->create(), 'api')
            ->postJson("/api/v1/admin/calls/{$call->id}/report")
            ->assertForbidden();
    }

    public function test_unknown_call_returns_404(): void
    {
        $this->signInAsAdmin();

        $this->postJson('/api/v1/admin/calls/99999/report')->assertNotFound();
    }

    /**
     * @return array<string, array{CallStatus}>
     */
    public static function nonDoneStatuses(): array
    {
        return [
            'pending' => [CallStatus::Pending],
            'processing' => [CallStatus::Processing],
            'failed' => [CallStatus::Failed],
        ];
    }

    #[DataProvider('nonDoneStatuses')]
    public function test_non_done_call_returns_409_conflict(CallStatus $status): void
    {
        $this->signInAsAdmin();
        $call = Call::factory()->create(['status' => $status]);

        $this->postJson("/api/v1/admin/calls/{$call->id}/report", [
            'title' => 'Judul laporan',
            'description' => 'Deskripsi laporan',
        ])
            ->assertConflict()
            ->assertJsonPath('code', 'invalid_call_status')
            ->assertJsonPath('current_status', $status->value);

        $this->assertNull($call->refresh()->report_id);
        $this->assertDatabaseCount('reports', 0);
    }

    public function test_already_converted_call_returns_409_conflict(): void
    {
        $this->signInAsAdmin();
        $call = Call::factory()->done()->create();

        $this->postJson("/api/v1/admin/calls/{$call->id}/report", ['location' => 'Jl. Darmo'])->assertCreated();

        $this->postJson("/api/v1/admin/calls/{$call->id}/report")
            ->assertConflict()
            ->assertJsonPath('code', 'call_already_converted')
            ->assertJsonPath('current_status', 'done');

        $this->assertDatabaseCount('reports', 1);
    }

    public function test_validation_errors_return_422(): void
    {
        $this->signInAsAdmin();
        $call = Call::factory()->done()->create();

        $this->postJson("/api/v1/admin/calls/{$call->id}/report", [
            'title' => str_repeat('a', 101),
            'description' => str_repeat('b', 2001),
            'tags' => ['a', 'b', 'c', 'd', 'e', 'f'],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['title', 'description', 'tags']);

        $this->postJson("/api/v1/admin/calls/{$call->id}/report", [
            'tags' => ['tag tidak valid!'],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['tags.0']);

        // Panggilan done tanpa suggested_title maupun summary dan tanpa override -> 422.
        $emptyCall = Call::factory()->done()->create([
            'suggested_title' => null,
            'summary' => null,
        ]);

        $this->postJson("/api/v1/admin/calls/{$emptyCall->id}/report")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['title', 'description']);
    }

    public function test_a_report_from_a_call_needs_a_location(): void
    {
        $this->signInAsAdmin();
        $call = Call::factory()->done()->create();

        $this->postJson("/api/v1/admin/calls/{$call->id}/report", ['location' => '  '])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('location');

        $this->postJson("/api/v1/admin/calls/{$call->id}/report", ['latitude' => -7.29])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('longitude');

        $this->assertDatabaseCount('reports', 0);
    }
}
