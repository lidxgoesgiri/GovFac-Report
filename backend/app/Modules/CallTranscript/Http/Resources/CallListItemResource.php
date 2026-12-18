<?php

namespace App\Modules\CallTranscript\Http\Resources;

use App\Modules\CallTranscript\Models\Call;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;

/**
 * One row of the hotline call list. Phone numbers are masked; `match` is the first transcript line
 * containing the search keyword.
 *
 * @mixin Call
 */
class CallListItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            ...CallResource::basics($this->resource, maskPhone: true),
            'excerpt' => $this->summary !== null ? Str::limit($this->summary, 160) : null,
            'match' => $this->relationLoaded('segments') ? $this->segments->first()?->text : null,
        ];
    }
}
