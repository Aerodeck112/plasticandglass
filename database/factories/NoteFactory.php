<?php

namespace Database\Factories;

use App\Models\Lead;
use App\Models\Note;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Note>
 */
class NoteFactory extends Factory
{
    protected $model = Note::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'body' => 'Notă de test.',
            'notable_type' => (new Lead)->getMorphClass(),
            'notable_id' => Lead::factory(),
        ];
    }
}
