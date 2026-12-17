<?php

namespace Database\Factories;

use App\Enums\LeadType;
use App\Models\Lead;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Lead>
 */
class LeadFactory extends Factory
{
    protected $model = Lead::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'type' => LeadType::Quote,
            'title' => 'Solicitare test '.fake()->unique()->numberBetween(1, 999999),
            'source' => 'website',
            'contact_name' => 'Client Test',
            'contact_email' => fake()->safeEmail(),
            'contact_phone' => '07'.fake()->numerify('########'),
        ];
    }
}
