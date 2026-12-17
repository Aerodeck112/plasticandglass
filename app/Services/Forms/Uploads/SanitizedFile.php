<?php

namespace App\Services\Forms\Uploads;

/** A file that passed inspection; `path` points to the cleaned copy (EXIF-free for images). */
final class SanitizedFile
{
    public function __construct(
        public readonly string $path,
        public readonly string $mime,
        public readonly string $extension,
        public readonly int $size,
        public readonly string $sha256,
        public readonly string $originalName,
        public readonly bool $isImage,
        public readonly ?int $width = null,
        public readonly ?int $height = null,
    ) {}
}
