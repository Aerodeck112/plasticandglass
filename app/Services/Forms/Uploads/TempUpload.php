<?php

namespace App\Services\Forms\Uploads;

/** A sanitised file waiting in the visitor's temporary bucket. */
final class TempUpload
{
    public function __construct(
        public readonly string $id,
        public readonly string $form,
        public readonly string $field,
        public readonly string $path,       // relative to the private disk
        public readonly string $name,
        public readonly string $mime,
        public readonly int $size,
        public readonly string $sha256,
        public readonly int $position = 0,
    ) {}

    public function isImage(): bool
    {
        return str_starts_with($this->mime, 'image/');
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return ['id' => $this->id, 'field' => $this->field, 'name' => $this->name, 'mime' => $this->mime, 'size' => $this->size, 'image' => $this->isImage()];
    }
}
