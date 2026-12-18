<?php

namespace App\Modules\CallTranscript\Database\Factories;

use App\Modules\CallTranscript\Enums\CallCategory;
use App\Modules\CallTranscript\Enums\CallStatus;
use App\Modules\CallTranscript\Models\Call;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Call>
 */
class CallFactory extends Factory
{
    protected $model = Call::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $calledAt = fake()->dateTimeBetween('-3 days');
        $number = '+62812'.fake()->numerify('########');

        return [
            'drive_file_id' => fake()->unique()->regexify('[A-Za-z0-9_-]{28}'),
            'file_name' => $calledAt->format('Y-m-d_H-i').'_'.$number.'.m4a',
            'md5_checksum' => fake()->md5(),
            'size_bytes' => fake()->numberBetween(50_000, 5_000_000),
            'phone_number' => $number,
            'called_at' => $calledAt,
            'status' => CallStatus::Pending,
        ];
    }

    public function done(): static
    {
        return $this->state(fn (): array => [
            'status' => CallStatus::Done,
            'suggested_title' => 'Laporan jalan berlubang di depan pasar',
            'summary' => "- Penelepon melaporkan jalan berlubang cukup dalam.\n- Petugas mencatat lokasi untuk tindak lanjut.",
            'category' => CallCategory::FacilityReport,
            'suggested_tags' => ['jalan-rusak'],
            'me_confidence' => 0.85,
            'duration_seconds' => 95,
            'processed_at' => now(),
        ]);
    }

    public function failed(): static
    {
        return $this->state(fn (): array => [
            'status' => CallStatus::Failed,
            'error_message' => 'Gemini tidak bisa dihubungi.',
        ]);
    }
}
