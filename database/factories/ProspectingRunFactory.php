<?php

namespace Database\Factories;

use App\Models\ProspectingRun;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProspectingRun>
 */
class ProspectingRunFactory extends Factory
{
    protected $model = ProspectingRun::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'started_at' => now(),
        ];
    }
}
