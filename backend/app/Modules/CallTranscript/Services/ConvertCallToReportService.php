<?php

namespace App\Modules\CallTranscript\Services;

use App\Modules\Auth\Models\User;
use App\Modules\CallTranscript\Enums\CallStatus;
use App\Modules\CallTranscript\Exceptions\CallStateConflict;
use App\Modules\CallTranscript\Models\Call;
use App\Modules\CallTranscript\Repositories\CallRepository;
use App\Modules\Report\Contracts\ReportCreator;
use App\Modules\Report\Models\Report;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ConvertCallToReportService
{
    private const MAX_TITLE_LENGTH = 100;

    private const MAX_DESCRIPTION_LENGTH = 2000;

    private const MAX_TAGS = 5;

    private const MAX_TAG_LENGTH = 30;

    public function __construct(
        private readonly CallRepository $calls,
        private readonly ReportCreator $reports,
    ) {}

    /**
     * Konversi panggilan hotline berstatus `done` menjadi laporan `admin_review`.
     *
     * Nomor penelepon tetap disimpan di tabel `calls` dan tidak pernah disalin ke laporan.
     *
     * Laporan butuh titik peta atau nama jalan/patokan, supaya petugas tahu tempat perbaikannya.
     *
     * @param  array{title?: string|null, description?: string|null, tags?: list<string>|null, latitude?: float|int|string|null, longitude?: float|int|string|null, location?: string|null}  $overrides
     * @return array{call: Call, report: Report}
     *
     * @throws ModelNotFoundException
     * @throws CallStateConflict
     * @throws ValidationException
     */
    public function convert(int $callId, User $admin, array $overrides = []): array
    {
        return DB::transaction(function () use ($callId, $admin, $overrides): array {
            $call = $this->calls->lockByIdOrFail($callId);

            if ($call->status !== CallStatus::Done) {
                throw new CallStateConflict(
                    $call->status,
                    'Hanya panggilan yang sudah selesai diproses yang dapat dijadikan laporan.',
                );
            }

            if ($call->report_id !== null) {
                throw new CallStateConflict(
                    $call->status,
                    'Panggilan ini sudah pernah dijadikan laporan.',
                    'call_already_converted',
                );
            }

            $title = $this->resolveTitle($call, $overrides['title'] ?? null);
            $description = $this->resolveDescription($call, $overrides['description'] ?? null);
            $tags = $this->resolveTags($call, array_key_exists('tags', $overrides) ? $overrides['tags'] : null);

            $location = trim((string) ($overrides['location'] ?? ''));
            $hasPoint = isset($overrides['latitude'], $overrides['longitude']);

            $errors = [];

            if ($title === '') {
                $errors['title'] = ['Judul laporan wajib diisi karena panggilan belum memiliki judul saran.'];
            }

            if ($description === '') {
                $errors['description'] = ['Deskripsi laporan wajib diisi karena panggilan belum memiliki ringkasan.'];
            }

            if ($location === '' && ! $hasPoint) {
                $errors['location'] = ['Tandai titik di peta atau isi nama jalan/patokan lokasi kerusakan.'];
            }

            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            $report = $this->reports->createFromHotline($admin, [
                'title' => $title,
                'description' => $description,
                'tags' => $tags,
                'latitude' => $hasPoint ? (float) $overrides['latitude'] : null,
                'longitude' => $hasPoint ? (float) $overrides['longitude'] : null,
                'location' => $location === '' ? null : $location,
            ]);

            $this->calls->markConverted($call, $report->id, $admin->id);
            $call->refresh();

            return [
                'call' => $call,
                'report' => $report,
            ];
        });
    }

    private function resolveTitle(Call $call, ?string $override): string
    {
        if ($override !== null && trim($override) !== '') {
            return trim($override);
        }

        if ($call->suggested_title === null || trim($call->suggested_title) === '') {
            return '';
        }

        return mb_substr(trim($call->suggested_title), 0, self::MAX_TITLE_LENGTH);
    }

    private function resolveDescription(Call $call, ?string $override): string
    {
        if ($override !== null && trim($override) !== '') {
            return trim($override);
        }

        if ($call->summary === null || trim($call->summary) === '') {
            return '';
        }

        return mb_substr(trim($call->summary), 0, self::MAX_DESCRIPTION_LENGTH);
    }

    /**
     * @param  list<string>|null  $override
     * @return list<string>
     */
    private function resolveTags(Call $call, ?array $override): array
    {
        $rawTags = $override ?? (is_array($call->suggested_tags) ? $call->suggested_tags : []);

        $normalized = [];
        foreach ($rawTags as $tag) {
            if (! is_string($tag)) {
                continue;
            }

            $clean = mb_substr(mb_strtolower(ltrim(trim($tag), '#')), 0, self::MAX_TAG_LENGTH);

            if ($clean === '' || in_array($clean, $normalized, true)) {
                continue;
            }

            $normalized[] = $clean;

            if (count($normalized) >= self::MAX_TAGS) {
                break;
            }
        }

        return $normalized;
    }
}
