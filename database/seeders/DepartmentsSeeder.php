<?php

namespace Database\Seeders;

use App\Models\Department;
use Illuminate\Database\Seeder;

/**
 * Default workshop departments. Idempotent (matched by name).
 */
class DepartmentsSeeder extends Seeder
{
    public const DEPARTMENTS = [
        'Tinichigerie' => 'warning',
        'Vopsitorie' => 'danger',
        'Parbrize' => 'info',
        'Mecanică' => 'primary',
        'Diagnoză' => 'success',
    ];

    public function run(): void
    {
        $order = 0;

        foreach (self::DEPARTMENTS as $name => $color) {
            $order += 10;

            Department::query()->firstOrCreate(['name' => $name], ['color' => $color, 'sort_order' => $order]);
        }
    }
}
