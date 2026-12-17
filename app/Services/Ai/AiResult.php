<?php

namespace App\Services\Ai;

/**
 * Result of an AI call. Callers must treat `text` as a draft to be reviewed by a human.
 *
 * Contract used by all modules: `ok`, `text`, `error`. The remaining fields are informational.
 */
final class AiResult
{
    /**
     * @param  array<string, mixed>  $meta
     */
    public function __construct(
        public readonly bool $ok,
        public readonly ?string $text = null,
        public readonly ?string $error = null,
        public readonly int $tokensIn = 0,
        public readonly int $tokensOut = 0,
        public readonly float $cost = 0.0,
        public readonly ?string $errorCode = null,
        public readonly array $meta = [],
    ) {}

    /**
     * @param  array<string, mixed>  $meta
     */
    public static function success(string $text, int $tokensIn = 0, int $tokensOut = 0, float $cost = 0.0, array $meta = []): self
    {
        return new self(true, $text, null, $tokensIn, $tokensOut, $cost, null, $meta);
    }

    public static function failure(string $error, ?string $errorCode = null): self
    {
        return new self(false, null, $error, 0, 0, 0.0, $errorCode);
    }
}
