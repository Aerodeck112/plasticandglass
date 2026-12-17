<?php

namespace Database\Seeders;

use App\Models\Menu;
use Illuminate\Database\Seeder;

/**
 * Empty menu skeleton (no items – those are created by the content seeders / the administrator). Idempotent.
 */
class MenusSeeder extends Seeder
{
    public const MENUS = [
        'main' => 'Meniu principal',
        'footer-1' => 'Subsol – coloana 1',
        'footer-2' => 'Subsol – coloana 2',
        'footer-legal' => 'Subsol – informații legale',
    ];

    public function run(): void
    {
        foreach (self::MENUS as $key => $name) {
            Menu::query()->firstOrCreate(['key' => $key], ['name' => $name]);
        }
    }
}
