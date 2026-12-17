<?php

namespace Database\Factories;

use App\Enums\ConsentType;
use App\Models\ConsentLog;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ConsentLog>
 */
class ConsentLogFactory extends Factory
{
    protected $model = ConsentLog::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'email' => fake()->safeEmail(),
            'type' => ConsentType::ProcessingNotice,
            'granted' => true,
            'source' => 'test',
        ];
    }
}
