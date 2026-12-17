<?php

namespace App\Services\Prospecting\Connectors;

class ConnectorTestResult
{
    /**
     * @param  array<int, string>  $sample  a few company names found (for the admin to eyeball)
     */
    public function __construct(
        public bool $ok,
        public string $message,
        public array $sample = [],
    ) {}
}
