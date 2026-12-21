<?php

namespace App\Modules\CallTranscript\Http\Resources;

use App\Modules\CallTranscript\Models\ActionItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ActionItem
 */
class ActionItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'description' => $this->description,
            'done' => $this->done_at !== null,
            'done_at' => $this->done_at,
            'done_by' => $this->whenLoaded('doneBy', fn (): array => ['id' => $this->doneBy->id, 'name' => $this->doneBy->name]),
            'call' => $this->whenLoaded('call', fn (): array => [
                'id' => $this->call->id,
                'label' => $this->call->maskedLabel(),
                'called_at' => ($this->call->called_at ?? $this->call->created_at)?->toIso8601String(),
            ]),
        ];
    }
}
