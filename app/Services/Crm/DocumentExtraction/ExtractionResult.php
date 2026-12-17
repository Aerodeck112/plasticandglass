<?php

namespace App\Services\Crm\DocumentExtraction;

final class ExtractionResult
{
    /** @param array<string, ?string> $fields */
    public function __construct(public readonly bool $ok, public readonly array $fields = [], public readonly ?string $error = null) {}

    /** @param array<string, ?string> $fields */
    public static function success(array $fields): self
    {
        return new self(true, $fields);
    }

    public static function failure(string $error): self
    {
        return new self(false, [], $error);
    }
}
