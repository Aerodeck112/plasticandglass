<?php

namespace Database\Factories;

use App\Models\ClaimDocumentType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ClaimDocumentType>
 */
class ClaimDocumentTypeFactory extends Factory
{
    protected $model = ClaimDocumentType::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'key' => 'doc_'.fake()->unique()->numberBetween(1, 999999),
            'name' => 'Document test',
            'required_for' => ['RCA', 'CASCO'],
        ];
    }
}
