<?php

namespace Database\Factories;

use App\Models\WorkshopResource;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WorkshopResource>
 */
class WorkshopResourceFactory extends Factory
{
    protected $model = WorkshopResource::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Resursă test '.fake()->unique()->numberBetween(1, 999999),
            'type' => 'lift',
        ];
    }
}
