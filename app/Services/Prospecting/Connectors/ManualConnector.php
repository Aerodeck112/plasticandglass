<?php

namespace App\Services\Prospecting\Connectors;

use App\Enums\ProspectSourceType;
use App\Models\ProspectSource;

/**
 * Manual entry: prospects are typed in by staff in the admin panel; nothing is discovered automatically.
 * The pipeline still enriches / scores manually added prospects.
 */
class ManualConnector implements ProspectSourceConnector
{
    public function type(): ProspectSourceType
    {
        return ProspectSourceType::Manual;
    }

    public function discover(ProspectSource $source, ?array $cursor, int $limit): DiscoveryBatch
    {
        return new DiscoveryBatch;
    }

    public function test(ProspectSource $source): ConnectorTestResult
    {
        return new ConnectorTestResult(true, (string) __('growth.sources.test.manual'));
    }

    public function validateConfig(array $config): array
    {
        return [];
    }
}
