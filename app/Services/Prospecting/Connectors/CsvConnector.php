<?php

namespace App\Services\Prospecting\Connectors;

use App\Enums\ProspectSourceType;
use App\Models\ProspectSource;

/**
 * CSV import is an interactive admin action (upload → map columns → preview → import, see CsvProspectImporter);
 * the scheduled pipeline has nothing to discover for it but enriches / scores the imported prospects.
 */
class CsvConnector implements ProspectSourceConnector
{
    public function type(): ProspectSourceType
    {
        return ProspectSourceType::Csv;
    }

    public function discover(ProspectSource $source, ?array $cursor, int $limit): DiscoveryBatch
    {
        return new DiscoveryBatch;
    }

    public function test(ProspectSource $source): ConnectorTestResult
    {
        return new ConnectorTestResult(true, (string) __('growth.sources.test.csv'));
    }

    public function validateConfig(array $config): array
    {
        return [];
    }
}
