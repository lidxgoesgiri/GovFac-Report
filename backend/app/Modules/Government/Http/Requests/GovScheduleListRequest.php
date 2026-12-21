<?php

namespace App\Modules\Government\Http\Requests;

use App\Modules\Shared\Support\Pagination;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Paging for the schedule list and the audit log.
 */
class GovScheduleListRequest extends FormRequest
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
            'per_page' => Pagination::rules(),
        ];
    }

    public function perPage(): int
    {
        return (int) $this->validated('per_page', Pagination::DEFAULT_PER_PAGE);
    }

    /**
     * Today in Jakarta, as YYYY-MM-DD.
     */
    public function today(): string
    {
        return now(CreateScheduleRequest::TIMEZONE)->toDateString();
    }
}
