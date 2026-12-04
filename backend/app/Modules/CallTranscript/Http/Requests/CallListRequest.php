<?php

namespace App\Modules\CallTranscript\Http\Requests;

use App\Modules\CallTranscript\Enums\CallStatus;
use App\Modules\CallTranscript\Services\Gemini\Transcript;
use App\Modules\Shared\Support\Pagination;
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
            'tag' => ['nullable', Rule::in(Transcript::TAGS)],
            'status' => ['nullable', Rule::enum(CallStatus::class)],
            'per_page' => Pagination::rules(),
        ];
    }

    public function keyword(): string
    {
        return trim((string) $this->validated('q'));
    }

    public function tag(): ?string
    {
        return $this->validated('tag');
    }

    public function status(): ?CallStatus
    {
        return CallStatus::tryFrom((string) $this->validated('status'));
    }

    public function perPage(): int
    {
        return (int) $this->validated('per_page', Pagination::DEFAULT_PER_PAGE);
    }
}
