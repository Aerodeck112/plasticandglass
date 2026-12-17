<?php

namespace Database\Factories;

use App\Models\Attachment;
use App\Models\DocumentExtraction;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DocumentExtraction>
 */
class DocumentExtractionFactory extends Factory
{
    protected $model = DocumentExtraction::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'attachment_id' => Attachment::factory(),
        ];
    }
}
