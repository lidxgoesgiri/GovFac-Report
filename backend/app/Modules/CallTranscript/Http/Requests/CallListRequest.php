<?php

namespace App\Modules\CallTranscript\Http\Requests;

use App\Modules\CallTranscript\Enums\CallCategory;
use App\Modules\CallTranscript\Enums\CallStatus;
use App\Modules\CallTranscript\Support\RecordingFileName;
use App\Modules\Shared\Support\Pagination;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CallListRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', Rule::enum(CallCategory::class)],
            'tag' => ['nullable', 'string', 'max:50'],
            'status' => ['nullable', Rule::enum(CallStatus::class)],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'per_page' => Pagination::rules(),
        ];
    }

    public function keyword(): string
    {
        return trim((string) $this->validated('q'));
    }

    public function category(): ?CallCategory
    {
        return CallCategory::tryFrom((string) $this->validated('category'));
    }

    public function tag(): ?string
    {
        $tag = $this->validated('tag');

        return is_string($tag) && trim($tag) !== '' ? trim($tag) : null;
    }

    public function status(): ?CallStatus
    {
        return CallStatus::tryFrom((string) $this->validated('status'));
    }

    /**
     * `from` and `to` are whole days in Jakarta, both inclusive, like the call times on screen.
     */
    public function from(): ?CarbonImmutable
    {
        return $this->day('from')?->startOfDay()->utc();
    }

    public function to(): ?CarbonImmutable
    {
        return $this->day('to')?->endOfDay()->utc();
    }

    private function day(string $field): ?CarbonImmutable
    {
        $day = $this->validated($field);

        return $day === null ? null : CarbonImmutable::createFromFormat('Y-m-d', $day, RecordingFileName::TIMEZONE);
    }

    public function perPage(): int
    {
        return (int) $this->validated('per_page', Pagination::DEFAULT_PER_PAGE);
    }
}
