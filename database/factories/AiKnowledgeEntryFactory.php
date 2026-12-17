<?php

namespace Database\Factories;

use App\Models\AiKnowledgeEntry;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AiKnowledgeEntry>
 */
class AiKnowledgeEntryFactory extends Factory
{
    protected $model = AiKnowledgeEntry::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'title' => 'Intrare test',
            'content' => 'Conținut de test pentru baza de cunoștințe.',
            'is_published' => true,
        ];
    }
}
