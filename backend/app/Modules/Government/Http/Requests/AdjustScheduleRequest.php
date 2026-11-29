<?php

namespace App\Modules\Government\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AdjustScheduleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Whether a past start date is allowed depends on the current schedule, so the
     * service checks that part.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'start_date' => ['required', 'date_format:Y-m-d'],
            'target_end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'reason' => ['required', 'string', 'max:1000'],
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

    public function reason(): string
    {
        return $this->validated('reason');
    }

    /**
     * Today in Jakarta, as YYYY-MM-DD.
     */
    public function today(): string
    {
        return now(CreateScheduleRequest::TIMEZONE)->toDateString();
    }
}
