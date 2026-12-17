<?php

namespace App\Services\Prospecting\Connectors;

use App\Services\Prospecting\ProspectCandidate;

class DiscoveryBatch
{
    /**
     * @param  array<int, ProspectCandidate>  $candidates
     * @param  array<string, mixed>|null  $nextCursor  null = the source is exhausted for this run
     * @param  array<int, string>  $messages  human readable log lines (Romanian)
     */
    public function __construct(
        public array $candidates = [],
        public ?array $nextCursor = null,
        public array $messages = [],
    ) {}
}
