<?php

namespace Database\Factories;

use App\Enums\AttachmentCategory;
use App\Models\Attachment;
use App\Models\Lead;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Attachment>
 */
class AttachmentFactory extends Factory
{
    protected $model = Attachment::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'path' => 'attachments/test/'.Str::uuid().'.pdf',
            'original_name' => 'document-test.pdf',
            'mime' => 'application/pdf',
            'size' => 2048,
            'sha256' => hash('sha256', Str::random(20)),
            'category' => AttachmentCategory::Document->value,
            'attachable_type' => (new Lead)->getMorphClass(),
            'attachable_id' => Lead::factory(),
        ];
    }
}
