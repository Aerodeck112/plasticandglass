<?php

namespace Database\Factories;

use App\Models\BeforeAfter;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BeforeAfter>
 */
class BeforeAfterFactory extends Factory
{
    protected $model = BeforeAfter::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'title' => 'Test '.fake()->unique()->words(2, true),
            'is_published' => true,
        ];
    }
}
