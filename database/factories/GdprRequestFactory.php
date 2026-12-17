<?php

namespace Database\Factories;

use App\Enums\GdprRequestType;
use App\Models\GdprRequest;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<GdprRequest>
 */
class GdprRequestFactory extends Factory
{
    protected $model = GdprRequest::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'type' => GdprRequestType::Access,
            'requester_name' => 'Client Test',
            'email' => fake()->safeEmail(),
        ];
    }
}
