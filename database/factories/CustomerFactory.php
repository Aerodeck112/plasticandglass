<?php

namespace Database\Factories;

use App\Enums\CustomerType;
use App\Models\Customer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Customer>
 */
class CustomerFactory extends Factory
{
    protected $model = Customer::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'type' => CustomerType::Person,
            'first_name' => 'Client',
            'last_name' => 'Test '.fake()->unique()->numberBetween(1, 999999),
            'email' => fake()->unique()->safeEmail(),
            'phone' => '07'.fake()->numerify('########'),
        ];
    }

    public function company(): static
    {
        return $this->state(fn () => [
            'type' => CustomerType::Company,
            'first_name' => null,
            'last_name' => null,
            'company_name' => 'Firma Test '.fake()->unique()->numberBetween(1, 999999).' SRL',
        ]);
    }
}
