<?php

namespace App\Providers\Modules;

use App\Console\Commands\Growth\CheckBouncesCommand;
use App\Console\Commands\Growth\DispatchCampaignsCommand;
use App\Console\Commands\Growth\ProspectRunCommand;
use App\Enums\ProspectSourceType;
use App\Services\EmailMarketing\EmailMarketingSettings;
use App\Services\Prospecting\Connectors\ConnectorRegistry;
use App\Services\Prospecting\Connectors\CsvConnector;
use App\Services\Prospecting\Connectors\DirectoryConnector;
use App\Services\Prospecting\Connectors\JsonApiConnector;
use App\Services\Prospecting\Connectors\ManualConnector;
use App\Services\Prospecting\Connectors\WebsiteConnector;
use App\Services\Prospecting\Http\DnsResolver;
use App\Services\Prospecting\Http\NativeDnsResolver;
use App\Services\Prospecting\Http\SafeHttpFetcher;
use App\Services\Prospecting\ProspectingSettings;
use App\Services\Prospecting\ServiceMatcher;
use App\Services\Prospecting\Support\AiGateway;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\ServiceProvider;

/**
 * Growth module wiring: B2B prospecting (connectors, guarded HTTP fetcher) and e-mail marketing.
 */
class GrowthServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ProspectingSettings::class);
        $this->app->singleton(EmailMarketingSettings::class);
        $this->app->bind(DnsResolver::class, NativeDnsResolver::class);
        $this->app->bind(AiGateway::class);
        $this->app->scoped(ServiceMatcher::class);

        // One fetcher per request / job, so robots.txt, per-host delays and the run budget are shared by all connectors.
        $this->app->scoped(SafeHttpFetcher::class, fn ($app) => new SafeHttpFetcher(
            $app->make(DnsResolver::class),
            $app->make(HttpFactory::class),
            $app->make(ProspectingSettings::class),
        ));

        $this->app->singleton(ConnectorRegistry::class, function ($app): ConnectorRegistry {
            $registry = new ConnectorRegistry($app);
            $registry->register(ProspectSourceType::Manual, ManualConnector::class);
            $registry->register(ProspectSourceType::Csv, CsvConnector::class);
            $registry->register(ProspectSourceType::Website, WebsiteConnector::class);
            $registry->register(ProspectSourceType::Api, JsonApiConnector::class);
            $registry->register(ProspectSourceType::Directory, DirectoryConnector::class);

            return $registry;
        });
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([ProspectRunCommand::class, DispatchCampaignsCommand::class, CheckBouncesCommand::class]);
        }
    }
}
