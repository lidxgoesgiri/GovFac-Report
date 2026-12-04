<?php

namespace App\Modules\CallTranscript\Http\Resources;

use App\Modules\CallTranscript\Models\ActionItem;
use App\Modules\CallTranscript\Models\Call;
use App\Modules\CallTranscript\Models\CallSegment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A call with its summary, action items and transcript. Each segment says whether the owner
 * ("Saya") spoke it, so the frontend can draw chat bubbles on the right side.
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
        $owner = $this->ownerSpeaker();

        return [
            ...self::basics($this->resource),
            'summary' => $this->summary,
            'error' => $this->error_message,
            'one_sided' => $this->one_sided,
            'me_confidence' => $this->me_confidence,
            'speakers_swapped' => $this->speakers_swapped,
            'audio_available' => $this->audio_path !== null && $this->audio_deleted_at === null,
            'audio_deleted' => $this->audio_deleted_at !== null,
            'segments' => $this->whenLoaded('segments', fn () => $this->segments->map(fn (CallSegment $segment): array => [
                'id' => $segment->id,
                'mine' => $segment->speaker === $owner,
                'start_ms' => $segment->start_ms,
                'end_ms' => $segment->end_ms,
                'text' => $segment->text,
            ])),
            'action_items' => $this->whenLoaded('actionItems', fn () => $this->actionItems->map(fn (ActionItem $item): array => [
                'id' => $item->id,
                'description' => $item->description,
                'done' => $item->done_at !== null,
            ])),
        ];
    }

    /**
     * Fields shared by the feed and the detail.
     *
     * @return array{id: int, label: string, phone_number: string|null, called_at: string|null, duration_seconds: int|null, status: string, tags: list<string>}
     */
    public static function basics(Call $call): array
    {
        return [
            'id' => $call->id,
            'label' => $call->label(),
            'phone_number' => $call->phone_number,
            'called_at' => ($call->called_at ?? $call->created_at)?->toIso8601String(),
            'duration_seconds' => $call->duration_seconds,
            'status' => $call->status->value,
            'tags' => $call->tags ?? [],
        ];
    }
}
