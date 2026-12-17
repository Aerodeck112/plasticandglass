<?php

namespace App\Platform\Security;

/**
 * Outcome of App\Platform\Security\UploadInspector::inspect().
 */
final class UploadResult
{
    public function __construct(
        public readonly bool $ok,
        public readonly ?string $error = null,
        public readonly ?string $mime = null,
        public readonly ?string $extension = null,
        /** Random, extension-normalised file name to store the upload under (never the client name). */
        public readonly ?string $safeName = null,
        public readonly int $size = 0,
        public readonly ?int $width = null,
        public readonly ?int $height = null,
        public readonly bool $isImage = false,
    ) {}

    public static function fail(string $error): self
    {
        return new self(false, $error);
    }
}
