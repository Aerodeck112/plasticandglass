<?php

namespace App\Services\Gdpr;

use DomainException;

/**
 * Thrown when a customer cannot be anonymised (open work orders / claims, missing reason or permission).
 */
class AnonymizationBlockedException extends DomainException
{
    /**
     * @param  array<int, string>  $blockers  human readable list (work order / claim numbers)
     */
    public function __construct(string $message, public array $blockers = [])
    {
        parent::__construct($message);
    }
}
