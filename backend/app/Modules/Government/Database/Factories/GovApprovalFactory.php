<?php

namespace App\Modules\Government\Database\Factories;

use App\Modules\Auth\Models\User;
use App\Modules\Government\Models\GovApproval;
use App\Modules\Report\Models\Report;
use App\Modules\Shared\Enums\ReportStatus;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<GovApproval>
 */
class GovApprovalFactory extends Factory
{
    protected $model = GovApproval::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'report_id' => Report::factory()->status(ReportStatus::GovApproved),
            'signer_id' => User::factory()->government(),
            'signer_name' => fake()->name(),
            'signer_title' => 'Kepala Dinas',
            'signature_path' => 'gov-signatures/'.fake()->uuid().'.png',
            'document_path' => null,
            'document_hash' => null,
            'signed_at' => now(),
        ];
    }
}
