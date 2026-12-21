<?php

namespace App\Modules\Verification\Http\Requests;

use App\Modules\Shared\Support\Pagination;
use Illuminate\Foundation\Http\FormRequest;

class AdminQueueRequest extends FormRequest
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
            'q' => ['sometimes', 'nullable', 'string', 'max:100'],
            'per_page' => Pagination::rules(),
        ];
    }

    public function search(): ?string
    {
        $search = trim((string) $this->validated('q', ''));

        return $search === '' ? null : $search;
    }

    public function perPage(): int
    {
        return (int) $this->validated('per_page', Pagination::DEFAULT_PER_PAGE);
    }
}
