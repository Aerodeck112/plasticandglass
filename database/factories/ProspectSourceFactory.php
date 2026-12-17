<?php

namespace Database\Factories;

use App\Models\ProspectSource;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProspectSource>
 */
class ProspectSourceFactory extends Factory
{
    protected $model = ProspectSource::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'key' => fake()->unique()->slug(2),
            'name' => 'Sursă test',
        ];
    }
}
