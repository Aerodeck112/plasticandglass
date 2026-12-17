<?php

namespace Database\Factories;

use App\Models\Faq;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Faq>
 */
class FaqFactory extends Factory
{
    protected $model = Faq::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'question' => 'Întrebare de test '.fake()->unique()->numberBetween(1, 99999).'?',
            'answer' => 'Răspuns de test.',
        ];
    }
}
