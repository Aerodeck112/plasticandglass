<?php

namespace Database\Factories;

use App\Models\Customer;
use App\Models\PortalToken;
use App\Support\Tokens;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<PortalToken>
 */
class PortalTokenFactory extends Factory
{
    protected $model = PortalToken::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'customer_id' => Customer::factory(),
            'token_hash' => Tokens::hash(Str::random(40)),
            'expires_at' => now()->addDays(30),
        ];
    }
}
