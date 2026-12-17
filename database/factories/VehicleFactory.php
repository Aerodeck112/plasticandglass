<?php

namespace Database\Factories;

use App\Models\Customer;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Vehicle>
 */
class VehicleFactory extends Factory
{
    protected $model = Vehicle::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'customer_id' => Customer::factory(),
            'make' => 'Dacia',
            'model' => 'Logan',
            'year' => 2020,
            'plate' => 'B'.fake()->unique()->numerify('###').'TST',
            'vin' => strtoupper(fake()->unique()->bothify('TESTVIN##########')),
        ];
    }
}
