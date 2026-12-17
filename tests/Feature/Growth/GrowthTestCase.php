<?php

namespace Tests\Feature\Growth;

use App\Models\User;
use App\Services\Prospecting\Http\DnsResolver;
use App\Services\Prospecting\Http\SafeHttpFetcher;
use App\Services\Prospecting\ProspectingSettings;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Base of the Growth tests: seeded RBAC, admin panel, NO real network (Http::preventStrayRequests + fake DNS)
 * and NO real mail (Mail::fake unless a test opts out to exercise the array transport).
 */
abstract class GrowthTestCase extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, array<int, string>> host => IPs answered by the fake resolver */
    protected array $dns = [];

    /** @var array<int, int> milliseconds the fetcher asked to sleep */
    protected array $sleeps = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Http::preventStrayRequests();
        Mail::fake();

        $this->app->instance(DnsResolver::class, new class($this) implements DnsResolver
        {
            public function __construct(private GrowthTestCase $test) {}

            public function resolve(string $host): array
            {
                return $this->test->resolveFake($host);
            }
        });

        $this->app->forgetInstance(SafeHttpFetcher::class);
        $this->app->scoped(SafeHttpFetcher::class, fn ($app) => new SafeHttpFetcher(
            $app->make(DnsResolver::class),
            $app->make(HttpFactory::class),
            $app->make(ProspectingSettings::class),
            function (int $ms): void {
                $this->sleeps[] = $ms;
            },
        ));
    }

    public function resolveFake(string $host): array
    {
        return $this->dns[$host] ?? ['93.184.216.34'];
    }

    protected function fetcher(): SafeHttpFetcher
    {
        return $this->app->make(SafeHttpFetcher::class);
    }

    protected function userWithRole(string $role): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole($role);

        return $user;
    }

    /** User with panel access + exactly the given permissions. */
    protected function userWithPermissions(array $permissions): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->givePermissionTo(array_merge(['admin.access'], $permissions));

        return $user;
    }

    protected function fixture(string $name): string
    {
        return (string) file_get_contents(__DIR__.'/fixtures/'.$name);
    }
}
