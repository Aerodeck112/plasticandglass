<?php

namespace Database\Factories;

use App\Models\EmailCampaign;
use App\Models\EmailContact;
use App\Models\EmailSend;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EmailSend>
 */
class EmailSendFactory extends Factory
{
    protected $model = EmailSend::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'campaign_id' => EmailCampaign::factory(),
            'contact_id' => EmailContact::factory(),
            'email' => fake()->safeEmail(),
        ];
    }
}
