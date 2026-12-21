<?php

namespace App\Modules\Government\Http\Requests;

use App\Modules\Report\Contracts\GovernmentReports;
use App\Modules\Shared\Enums\ReportStatus;
use App\Modules\Shared\Support\Pagination;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GovReportListRequest extends FormRequest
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
            'status' => ['sometimes', Rule::in(array_map(fn (ReportStatus $status): string => $status->value, GovernmentReports::VISIBLE_STATUSES))],
            'per_page' => Pagination::rules(),
        ];
    }

    public function status(): ?ReportStatus
    {
        return ReportStatus::tryFrom((string) $this->validated('status'));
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
