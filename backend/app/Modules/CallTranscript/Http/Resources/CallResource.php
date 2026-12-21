<?php

namespace App\Modules\CallTranscript\Http\Resources;

use App\Modules\CallTranscript\Models\ActionItem;
use App\Modules\CallTranscript\Models\Call;
use App\Modules\CallTranscript\Models\CallSegment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A hotline call with its suggested title, bulleted summary, category, tags, action items and transcript.
 * Each segment carries its resolved speaker label ('petugas' or 'penelepon').
 *
 * @mixin Call
 */
class CallResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            ...self::basics($this->resource, maskPhone: false),
            'masked_phone_number' => $this->maskedPhoneNumber(),
            'summary' => $this->summary,
            'error' => $this->error_message,
            'one_sided' => $this->one_sided,
            'speaker_confidence' => $this->me_confidence,
            'speakers_swapped' => $this->speakers_swapped,
            'audio_available' => $this->audio_path !== null && $this->audio_deleted_at === null,
            'audio_deleted' => $this->audio_deleted_at !== null,
            'segments' => $this->whenLoaded('segments', fn () => $this->segments->map(fn (CallSegment $segment): array => [
                'id' => $segment->id,
                'speaker' => $this->resolvedSpeaker($segment->speaker),
                'start_ms' => $segment->start_ms,
                'end_ms' => $segment->end_ms,
                'text' => $segment->text,
            ])),
            'action_items' => $this->whenLoaded('actionItems', fn () => $this->actionItems->map(fn (ActionItem $item): array => [
                'id' => $item->id,
                'description' => $item->description,
                'done' => $item->done_at !== null,
                'done_at' => $item->done_at,
                'done_by' => $item->doneBy === null ? null : ['id' => $item->doneBy->id, 'name' => $item->doneBy->name],
            ])),
        ];
    }

    /**
     * Fields shared by the list and the detail.
     *
     * @return array{
     *     id: int,
     *     label: string,
     *     suggested_title: string|null,
     *     phone_number: string|null,
     *     called_at: string|null,
     *     duration_seconds: int|null,
     *     status: string,
     *     category: string|null,
     *     suggested_tags: list<string>,
     *     report_id: int|null,
     *     converted_by: int|null,
     *     report: array{id: int, code: string|null, title: string, status: string}|null,
     *     converter: array{id: int, name: string}|null
     * }
     */
    public static function basics(Call $call, bool $maskPhone = true): array
    {
        return [
            'id' => $call->id,
            'label' => $maskPhone ? $call->maskedLabel() : $call->label(),
            'suggested_title' => $call->suggested_title,
            'phone_number' => $maskPhone ? $call->maskedPhoneNumber() : $call->phone_number,
            'called_at' => ($call->called_at ?? $call->created_at)?->toIso8601String(),
            'duration_seconds' => $call->duration_seconds,
            'status' => $call->status->value,
            'category' => $call->category?->value,
            'suggested_tags' => $call->suggested_tags ?? [],
            'report_id' => $call->report_id,
            'converted_by' => $call->converted_by,
            'report' => $call->relationLoaded('report') && $call->report !== null ? [
                'id' => $call->report->id,
                'code' => $call->report->code,
                'title' => $call->report->title,
                'status' => $call->report->status->value,
            ] : null,
            'converter' => $call->relationLoaded('converter') && $call->converter !== null ? [
                'id' => $call->converter->id,
                'name' => $call->converter->name,
            ] : null,
        ];
    }
}
