<?php

namespace App\Modules\Government\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CreateScheduleRequest extends FormRequest
{
    /**
     * Work happens in Indonesia, so "today" is the date in Jakarta, not in UTC.
     */
    public const TIMEZONE = 'Asia/Jakarta';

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
            'start_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.now(self::TIMEZONE)->toDateString()],
            'target_end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'executor_name' => ['required', 'string', 'max:150'],
            'note' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ];
    }

    public function startDate(): string
    {
        return $this->validated('start_date');
    }

    public function targetEndDate(): string
    {
        return $this->validated('target_end_date');
    }

    public function executorName(): string
    {
        return $this->validated('executor_name');
    }

    public function note(): ?string
    {
        return $this->validated('note');
    }
}
