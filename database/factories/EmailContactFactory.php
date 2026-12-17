<?php

namespace Database\Factories;

use App\Enums\ConsentBasis;
use App\Enums\EmailContactStatus;
use App\Models\EmailContact;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EmailContact>
 */
class EmailContactFactory extends Factory
{
    protected $model = EmailContact::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'email' => fake()->unique()->safeEmail(),
            'name' => 'Contact Test',
            'status' => EmailContactStatus::Subscribed,
            'consent_basis' => ConsentBasis::Consent,
            'consent_at' => now(),
            'consent_source' => 'test',
        ];
    }
}
