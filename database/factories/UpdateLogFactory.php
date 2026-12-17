<?php

namespace Database\Factories;

use App\Models\UpdateLog;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UpdateLog>
 */
class UpdateLogFactory extends Factory
{
    protected $model = UpdateLog::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'from_version' => '1.0.0',
            'to_version' => '1.0.1',
        ];
    }
}
