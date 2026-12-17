<?php

namespace Database\Factories;

use App\Enums\ClaimStatus;
use App\Models\Claim;
use App\Models\ClaimStatusChange;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ClaimStatusChange>
 */
class ClaimStatusChangeFactory extends Factory
{
    protected $model = ClaimStatusChange::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'claim_id' => Claim::factory(),
            'to_status' => ClaimStatus::Submitted,
        ];
    }
}
