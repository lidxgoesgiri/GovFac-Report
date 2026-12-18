<?php

namespace App\Modules\CallTranscript\Http\Requests;

use App\Modules\CallTranscript\Enums\CallCategory;
use App\Modules\CallTranscript\Enums\CallStatus;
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
            'category' => ['nullable', Rule::enum(CallCategory::class)],
            'tag' => ['nullable', 'string', 'max:50'],
            'status' => ['nullable', Rule::enum(CallStatus::class)],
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

    public function perPage(): int
    {
        return (int) $this->validated('per_page', Pagination::DEFAULT_PER_PAGE);
    }
}
