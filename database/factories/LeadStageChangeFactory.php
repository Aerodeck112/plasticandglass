<?php

namespace Database\Factories;

use App\Models\Lead;
use App\Models\LeadStageChange;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LeadStageChange>
 */
class LeadStageChangeFactory extends Factory
{
    protected $model = LeadStageChange::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'lead_id' => Lead::factory(),
        ];
    }
}
