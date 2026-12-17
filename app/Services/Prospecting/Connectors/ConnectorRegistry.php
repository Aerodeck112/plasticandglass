<?php

namespace App\Services\Prospecting\Connectors;

use App\Enums\ProspectSourceType;
use Illuminate\Contracts\Container\Container;
use InvalidArgumentException;

/**
 * Connectors keyed by ProspectSourceType. Other modules may register / replace a connector from a service provider.
 */
class ConnectorRegistry
{
    /** @var array<string, class-string<ProspectSourceConnector>> */
    protected array $connectors = [];

    public function __construct(protected Container $container) {}

    /**
     * @param  class-string<ProspectSourceConnector>  $connector
     */
    public function register(ProspectSourceType $type, string $connector): void
    {
        $this->connectors[$type->value] = $connector;
    }

    public function for(ProspectSourceType $type): ProspectSourceConnector
    {
        if (! isset($this->connectors[$type->value])) {
            throw new InvalidArgumentException("No prospect source connector registered for [{$type->value}].");
        }

        return $this->container->make($this->connectors[$type->value]);
    }

    public function has(ProspectSourceType $type): bool
    {
        return isset($this->connectors[$type->value]);
    }
}
