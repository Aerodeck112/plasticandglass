<?php

namespace Database\Factories;

use App\Models\EmailList;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EmailList>
 */
class EmailListFactory extends Factory
{
    protected $model = EmailList::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Listă test '.fake()->unique()->numberBetween(1, 999999),
        ];
    }
}
