<?php

namespace Database\Factories;

use App\Enums\InsuranceType;
use App\Models\Claim;
use App\Models\Customer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Claim>
 */
class ClaimFactory extends Factory
{
    protected $model = Claim::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'customer_id' => Customer::factory(),
            'insurance_type' => InsuranceType::CASCO,
            'event_date' => now()->subDays(3)->toDateString(),
            'event_description' => 'Descriere eveniment de test.',
        ];
    }
}
