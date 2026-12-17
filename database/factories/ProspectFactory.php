<?php

namespace Database\Factories;

use App\Models\Prospect;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Prospect>
 */
class ProspectFactory extends Factory
{
    protected $model = Prospect::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'company_name' => 'Firma Test '.fake()->unique()->numberBetween(1, 999999).' SRL',
            'locality' => 'Localitate Test',
            'source_key' => 'manual',
        ];
    }
}
