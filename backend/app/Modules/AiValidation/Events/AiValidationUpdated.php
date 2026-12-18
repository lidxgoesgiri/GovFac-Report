<?php

namespace App\Modules\AiValidation\Events;

use App\Modules\AiValidation\Contracts\AiValidationResult;
use App\Modules\AiValidation\Contracts\AiValidationStreamProgress;
use App\Modules\Report\Models\Report;
use App\Modules\Shared\Enums\ReportStatus;
use Carbon\CarbonInterface;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Broadcast immediately over Reverb while ValidateReport is running so the reporter's page
 * streams live AI analysis, auto-corrected fields, and status changes in real time without refresh.
 */
class AiValidationUpdated implements ShouldBroadcastNow
{
    use Dispatchable;

    /**
     * @param  list<string>  $reasons
     * @param  list<string>|null  $tags
     * @param  list<string>  $correctionSummary
     */
    public function __construct(
        public readonly int $reportId,
        public readonly int $reporterId,
        public readonly int $revision,
        public readonly string $phase,
        public readonly string $status,
        public readonly ?string $verdict = null,
        public readonly ?string $criticality = null,
        public readonly ?float $score = null,
        public readonly array $reasons = [],
        public readonly ?string $model = null,
        public readonly ?string $note = null,
        public readonly ?string $validatedAt = null,
        public readonly ?string $title = null,
        public readonly ?string $description = null,
        public readonly ?array $tags = null,
        public readonly bool $autoCorrected = false,
        public readonly array $correctionSummary = [],
    ) {}

    public static function started(Report $report, int $revision, ?string $model = null): self
    {
        return new self(
            reportId: $report->id,
            reporterId: $report->reporter_id,
            revision: $revision,
            phase: 'started',
            status: ReportStatus::AiValidation->value,
            model: $model,
        );
    }

    public static function progress(Report $report, int $revision, AiValidationStreamProgress $progress): self
    {
        return new self(
            reportId: $report->id,
            reporterId: $report->reporter_id,
            revision: $revision,
            phase: $progress->stage,
            status: ReportStatus::AiValidation->value,
            verdict: $progress->verdict,
            criticality: $progress->criticality,
            score: $progress->score,
            reasons: $progress->reasons,
            model: $progress->model,
        );
    }

    /**
     * @param  list<string>  $correctionSummary
     */
    public static function completed(
        Report $report,
        int $revision,
        AiValidationResult $result,
        ?CarbonInterface $validatedAt = null,
        bool $autoCorrected = false,
        array $correctionSummary = [],
    ): self {
        return new self(
            reportId: $report->id,
            reporterId: $report->reporter_id,
            revision: $revision,
            phase: 'completed',
            status: $result->verdict->nextStatus()->value,
            verdict: $result->verdict->value,
            criticality: $result->criticality?->value,
            score: $result->score,
            reasons: $result->reasons,
            model: $result->model,
            note: $result->note(),
            validatedAt: $validatedAt?->toIso8601ZuluString(),
            title: $report->title,
            description: $report->description,
            tags: $report->tags->pluck('name')->values()->all(),
            autoCorrected: $autoCorrected,
            correctionSummary: $correctionSummary,
        );
    }

    /**
     * @return list<Channel>
     */
    public function broadcastOn(): array
    {
        $channels = [new PrivateChannel("reports.{$this->reportId}")];

        if ($this->phase === 'completed') {
            $channels[] = new PrivateChannel("users.{$this->reporterId}.reports");
        }

        return $channels;
    }

    public function broadcastAs(): string
    {
        return 'ai.validation.updated';
    }

    /**
     * @return array{
     *     report_id: int,
     *     revision: int,
     *     phase: string,
     *     status: string,
     *     verdict: string|null,
     *     criticality: string|null,
     *     score: float|null,
     *     reasons: list<string>,
     *     model: string|null,
     *     note: string|null,
     *     validated_at: string|null,
     *     title: string|null,
     *     description: string|null,
     *     tags: list<string>|null,
     *     auto_corrected: bool,
     *     correction_summary: list<string>,
     * }
     */
    public function broadcastWith(): array
    {
        return [
            'report_id' => $this->reportId,
            'revision' => $this->revision,
            'phase' => $this->phase,
            'status' => $this->status,
            'verdict' => $this->verdict,
            'criticality' => $this->criticality,
            'score' => $this->score,
            'reasons' => $this->reasons,
            'model' => $this->model,
            'note' => $this->note,
            'validated_at' => $this->validatedAt,
            'title' => $this->title,
            'description' => $this->description,
            'tags' => $this->tags,
            'auto_corrected' => $this->autoCorrected,
            'correction_summary' => $this->correctionSummary,
        ];
    }
}
