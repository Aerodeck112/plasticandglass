<?php

namespace Database\Factories;

use App\Models\CronRun;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CronRun>
 */
class CronRunFactory extends Factory
{
    protected $model = CronRun::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'command' => 'schedule:run',
            'started_at' => now(),
        ];
    }
}
