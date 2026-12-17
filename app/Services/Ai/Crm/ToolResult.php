<?php

namespace App\Services\Ai\Crm;

/**
 * Outcome of a read-only assistant tool.
 *
 * `text` is a deterministic Romanian rendering (shown as-is when AI is not available); `data` is the minimal
 * structured payload handed to the model; `pii` lists personal values inside `data` so they can be pseudonymised;
 * `proposal` is a pending write the user may confirm later (never executed by the tool itself).
 */
final class ToolResult
{
    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, array<int, string|null>>  $pii
     * @param  array<string, mixed>|null  $proposal
     */
    public function __construct(
        public readonly string $text,
        public readonly array $data = [],
        public readonly array $pii = [],
        public readonly ?array $proposal = null,
        public readonly bool $isError = false,
    ) {}

    public static function error(string $message): self
    {
        return new self($message, ['error' => $message], [], null, true);
    }
}
