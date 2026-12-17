<?php

namespace App\Services\Prospecting\Connectors;

use App\Enums\ProspectSourceType;
use App\Models\ProspectSource;

/**
 * A source of B2B prospect candidates. Connectors must only use public, authorised sources and must do all
 * network access through SafeHttpFetcher. They return company-level data only.
 */
interface ProspectSourceConnector
{
    public function type(): ProspectSourceType;

    /**
     * Return the next batch of candidates. Called repeatedly with the cursor returned by the previous call
     * (null on the first call of a run) until `nextCursor` is null, so a run can be resumed in chunks.
     *
     * @param  array<string, mixed>|null  $cursor
     */
    public function discover(ProspectSource $source, ?array $cursor, int $limit): DiscoveryBatch;

    /**
     * Validate the configuration and, where it makes sense, do one harmless request.
     */
    public function test(ProspectSource $source): ConnectorTestResult;

    /**
     * Configuration errors (Romanian) – empty when the source can be enabled.
     *
     * @param  array<string, mixed>  $config
     * @return array<int, string>
     */
    public function validateConfig(array $config): array;
}
