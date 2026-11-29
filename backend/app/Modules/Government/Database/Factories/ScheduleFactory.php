<?php

namespace App\Modules\Government\Database\Factories;

use App\Modules\Auth\Models\User;
use App\Modules\Government\Models\Schedule;
use App\Modules\Report\Models\Report;
use App\Modules\Shared\Enums\ReportStatus;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Schedule>
 */
class ScheduleFactory extends Factory
{
    protected $model = Schedule::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'report_id' => Report::factory()->status(ReportStatus::Scheduled),
            'start_date' => now()->addWeek()->toDateString(),
            'target_end_date' => now()->addWeeks(3)->toDateString(),
            'executor_name' => 'CV '.fake()->lastName(),
            'note' => null,
            'created_by' => User::factory()->government(),
        ];
    }
}
