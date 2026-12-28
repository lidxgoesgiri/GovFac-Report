<?php

namespace App\Modules\AiValidation\Services;

use App\Modules\AiValidation\Contracts\AiValidationResult;
use App\Modules\AiValidation\Contracts\AiValidationStreamProgress;
use App\Modules\AiValidation\Contracts\AiValidator;
use App\Modules\AiValidation\Contracts\AiVerdict;
use App\Modules\AiValidation\Contracts\StreamingAiValidator;
use App\Modules\AiValidation\Events\AiValidationUpdated;
use App\Modules\AiValidation\Models\AiValidation;
use App\Modules\AiValidation\Repositories\AiValidationRepository;
use App\Modules\AiValidation\Support\AiImageMetadata;
use App\Modules\AiValidation\Support\PhotoOrigin;
use App\Modules\Report\Contracts\ReportContentReviser;
use App\Modules\Report\Contracts\ReportCriticalityWriter;
use App\Modules\Report\Contracts\ReportDuplicates;
use App\Modules\Report\Contracts\ReportStatusService;
use App\Modules\Report\Models\Report;
use App\Modules\Shared\Enums\ReasonCategory;
use App\Modules\Shared\Enums\ReportStatus;
use App\Modules\Shared\Exceptions\InvalidStatusTransition;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class AiValidationService
{
    public function __construct(
        private readonly AiValidator $validator,
        private readonly AiValidationRepository $validations,
        private readonly ReportStatusService $statuses,
        private readonly ReportCriticalityWriter $criticality,
        private readonly ReportContentReviser $reviser,
        private readonly ReportDuplicates $duplicates,
    ) {}

    public function validate(Report $report, int $revision): void
    {
        if (! $this->awaitsValidation($report, $revision)) {
            return;
        }

        // We compare with the reporter's own reports ourselves: the AI only ever sees this one.
        $duplicate = $this->duplicates->findActiveDuplicateOf($report);

        if ($duplicate !== null) {
            $this->record($report, $revision, $this->duplicateResult($duplicate));

            return;
        }

        // Costs nothing, and still stops these images when the AI provider is down.
        if ($this->hasGeneratedPhoto($report)) {
            $this->record($report, $revision, new AiValidationResult(
                AiVerdict::Fail,
                [PhotoOrigin::REJECTION, 'Berkas foto menyimpan keterangan bahwa gambar ini dibuat dengan AI.'],
            ));

            return;
        }

        $this->broadcast(AiValidationUpdated::started($report, $revision, $this->configuredModel()));

        $result = $this->validator instanceof StreamingAiValidator
            ? $this->validator->validateStreaming($report, function (AiValidationStreamProgress $progress) use ($report, $revision): void {
                $this->broadcast(AiValidationUpdated::progress($report, $revision, $progress));
            })
            : $this->validator->validate($report);

        $this->record($report, $revision, $result);
    }

    /**
     * Used once every attempt has failed, so the report never stays stuck in `ai_validation`.
     */
    public function recordUnavailable(Report $report, int $revision): void
    {
        if ($this->awaitsValidation($report, $revision)) {
            $this->record($report, $revision, AiValidationResult::unavailable());
        }
    }

    private function awaitsValidation(Report $report, int $revision): bool
    {
        return $report->status === ReportStatus::AiValidation && $report->revision === $revision;
    }

    private function hasGeneratedPhoto(Report $report): bool
    {
        $disk = Storage::disk(config('filesystems.default'));

        return $report->photos->contains(
            fn ($photo): bool => AiImageMetadata::marksAsGenerated((string) $disk->get($photo->path)),
        );
    }

    private function duplicateResult(Report $duplicate): AiValidationResult
    {
        return new AiValidationResult(
            verdict: AiVerdict::Fail,
            reasons: [sprintf(
                'Laporan ini sama dengan laporan Anda %s yang masih diproses. Pantau laporan itu, atau ubah isinya bila kerusakannya berbeda.',
                $duplicate->code ?? "#{$duplicate->getKey()}",
            )],
            reasonCategory: ReasonCategory::Duplicate,
        );
    }

    private function record(Report $report, int $revision, AiValidationResult $result): void
    {
        $autoCorrected = false;
        $correctionSummary = [];

        try {
            $validation = DB::transaction(function () use ($report, $revision, $result, &$autoCorrected, &$correctionSummary): AiValidation {
                $this->statuses->transition(
                    $report,
                    $result->verdict->nextStatus(),
                    note: $result->note(),
                    reasonCategory: $result->reasonCategory,
                );

                if ($result->criticality !== null) {
                    $this->criticality->assign($report, $result->criticality);
                }

                if ($result->verdict !== AiVerdict::Fail && $result->correction !== null) {
                    $autoCorrected = $this->reviser->reviseContent(
                        $report,
                        $result->correction->title,
                        $result->correction->description,
                        $result->correction->tags,
                    );

                    if ($autoCorrected) {
                        $correctionSummary = $result->correction->summary;
                    }
                }

                return $this->validations->create($report, $revision, $result);
            });
        } catch (InvalidStatusTransition) {
            // The reporter cancelled the report while we were validating it.
            return;
        }

        $report->loadMissing('tags');

        $this->broadcast(AiValidationUpdated::completed(
            $report,
            $revision,
            $result,
            $validation->created_at,
            $autoCorrected,
            $correctionSummary,
        ));
    }

    private function broadcast(AiValidationUpdated $event): void
    {
        // Broadcasting is best-effort so a WebSocket outage never stalls or breaks report validation.
        rescue(fn () => event($event), report: false);
    }

    private function configuredModel(): ?string
    {
        return match (true) {
            $this->validator instanceof ClaudeAiValidator => (string) config('services.anthropic.model', 'claude-haiku-5-5'),
            $this->validator instanceof GeminiAiValidator => (string) config('services.gemini.model'),
            $this->validator instanceof RuleBasedAiValidator => RuleBasedAiValidator::MODEL,
            default => null,
        };
    }
}
