<?php

namespace Database\Factories;

use App\Models\Quote;
use App\Models\QuoteVersion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<QuoteVersion>
 */
class QuoteVersionFactory extends Factory
{
    protected $model = QuoteVersion::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'quote_id' => Quote::factory(),
            'version' => 1,
            'snapshot' => ['quote' => [], 'items' => []],
        ];
    }
}
