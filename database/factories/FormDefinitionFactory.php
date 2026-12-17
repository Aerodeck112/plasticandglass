<?php

namespace Database\Factories;

use App\Models\FormDefinition;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FormDefinition>
 */
class FormDefinitionFactory extends Factory
{
    protected $model = FormDefinition::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'key' => fake()->unique()->slug(2),
            'name' => 'Formular test',
            'schema' => ['steps' => [['title' => 'Pas 1', 'fields' => [['type' => 'text', 'label' => 'Nume', 'name' => 'name', 'required' => true]]]]],
        ];
    }
}
