<?php

namespace Database\Seeders;

use App\Models\PipelineStage;
use Illuminate\Database\Seeder;

/**
 * Default sales pipeline. Idempotent: existing stages (matched by key) are left untouched,
 * so names/colours/order edited by an administrator survive re-seeding.
 */
class PipelineStagesSeeder extends Seeder
{
    public const STAGES = [
        // key => [name, color, is_won, is_lost, is_default]
        'new' => ['Lead nou', 'info', false, false, true],
        'contacted' => ['Contactat', 'primary', false, false, false],
        'needs_assessment' => ['Evaluare necesară', 'warning', false, false, false],
        'quote_preparing' => ['Ofertă în pregătire', 'warning', false, false, false],
        'quote_sent' => ['Ofertă trimisă', 'primary', false, false, false],
        'negotiation' => ['Negociere', 'warning', false, false, false],
        'quote_accepted' => ['Ofertă acceptată', 'success', false, false, false],
        'scheduled' => ['Programat', 'info', false, false, false],
        'in_progress' => ['Lucrare în desfășurare', 'primary', false, false, false],
        'won' => ['Finalizat', 'success', true, false, false],
        'lost' => ['Pierdut', 'danger', false, true, false],
    ];

    public function run(): void
    {
        $order = 0;

        foreach (self::STAGES as $key => [$name, $color, $won, $lost, $default]) {
            $order += 10;

            PipelineStage::query()->firstOrCreate(['key' => $key], [
                'name' => $name,
                'color' => $color,
                'sort_order' => $order,
                'is_won' => $won,
                'is_lost' => $lost,
                'is_default' => $default,
            ]);
        }
    }
}
