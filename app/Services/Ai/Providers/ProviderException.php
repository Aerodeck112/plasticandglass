<?php

namespace App\Services\Ai\Providers;

use RuntimeException;

/**
 * A provider call failed. The message is always sanitised: it never contains the API key, request headers
 * or the prompt – only a short error category and the HTTP status.
 */
class ProviderException extends RuntimeException
{
    public function __construct(
        public readonly string $category,
        public readonly ?int $status = null,
        ?string $detail = null,
    ) {
        parent::__construct(trim($category.($status ? " (HTTP {$status})" : '').($detail ? ': '.$detail : '')));
    }
}
