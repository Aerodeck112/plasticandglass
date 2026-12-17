<?php

namespace Tests\Feature\Growth;

use App\Enums\ProspectSourceType;
use App\Enums\RunStatus;
use App\Enums\RunTrigger;
use App\Filament\Pages\Growth\ProspectingSettingsPage;
use App\Filament\Resources\Growth\ProspectingRuns\Pages\ListProspectingRuns;
use App\Filament\Resources\Growth\ProspectingRuns\Pages\ViewProspectingRun;
use App\Filament\Resources\Growth\ProspectingRuns\ProspectingRunResource;
use App\Filament\Resources\Growth\ProspectSources\Pages\CreateProspectSource;
use App\Filament\Resources\Growth\ProspectSources\Pages\EditProspectSource;
use App\Filament\Resources\Growth\ProspectSources\Pages\ListProspectSources;
use App\Filament\Resources\Growth\ProspectSources\ProspectSourceResource;
use App\Jobs\Growth\RunProspectingChunk;
use App\Models\ProspectingRun;
use App\Models\ProspectSource;
use App\Services\Prospecting\ProspectingSettings;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

class ProspectingAdminTest extends GrowthTestCase
{
    public function test_a_new_website_source_is_stored_disabled_with_a_clean_config(): void
    {
        $this->actingAs($this->userWithRole('b2b-agent'));

        Livewire::test(CreateProspectSource::class)
            ->fillForm([
                'name' => 'Site-uri verificate',
                'key' => 'site-uri',
                'type' => ProspectSourceType::Website->value,
                'config' => ['urls' => "https://firma-unu.test\nfirma-doi.test\n"],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $source = ProspectSource::query()->where('key', 'site-uri')->firstOrFail();

        $this->assertFalse($source->is_enabled);
        $this->assertSame(ProspectSourceType::Website, $source->type);
        $this->assertSame(['urls' => ['https://firma-unu.test', 'firma-doi.test']], $source->config);
    }

    public function test_an_invalid_directory_config_is_refused(): void
    {
        $this->actingAs($this->userWithRole('b2b-agent'));

        Livewire::test(CreateProspectSource::class)
            ->fillForm([
                'name' => 'Listă', 'key' => 'lista', 'type' => ProspectSourceType::Directory->value,
                'config' => ['pages' => 'https://lista.test/membri', 'mode' => 'selectors', 'item_selector' => 'div::before', 'name_selector' => 'h3'],
            ])
            ->call('create')
            ->assertHasFormErrors(['name']);

        $this->assertSame(0, ProspectSource::query()->count());
    }

    public function test_the_api_secret_is_encrypted_and_never_sent_back_to_the_browser(): void
    {
        $this->actingAs($this->userWithRole('b2b-agent'));

        Livewire::test(CreateProspectSource::class)
            ->fillForm([
                'name' => 'API furnizor', 'key' => 'api-furnizor', 'type' => ProspectSourceType::Api->value,
                'config' => ['endpoint' => 'https://api.furnizor.test/companies', 'auth_header_name' => 'X-Api-Key', 'mapping' => ['company_name' => 'name', 'website' => 'site']],
                'auth_secret' => 'cheie-foarte-secreta',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $source = ProspectSource::query()->where('key', 'api-furnizor')->firstOrFail();
        $stored = $source->config['auth_header_value'];

        $this->assertNotSame('cheie-foarte-secreta', $stored);
        $this->assertSame('cheie-foarte-secreta', Crypt::decryptString($stored));
        $this->assertStringNotContainsString('cheie-foarte-secreta', (string) json_encode($source->getAttributes()));

        $edit = Livewire::test(EditProspectSource::class, ['record' => $source->getKey()])
            ->assertSet('data.auth_secret', null)
            ->assertSet('data.config.endpoint', 'https://api.furnizor.test/companies')
            ->assertDontSee($stored);

        $this->assertArrayNotHasKey('auth_header_value', $edit->get('data.config'));

        // Saving with an empty secret keeps the stored one.
        $edit->fillForm(['name' => 'API furnizor (actualizat)'])->call('save')->assertHasNoFormErrors();

        $source->refresh();
        $this->assertSame('API furnizor (actualizat)', $source->name);
        $this->assertSame('cheie-foarte-secreta', Crypt::decryptString($source->config['auth_header_value']));
    }

    public function test_enabling_needs_the_approve_permission_and_a_valid_config(): void
    {
        $valid = ProspectSource::query()->create(['key' => 'ok', 'name' => 'Valid', 'type' => 'website', 'config' => ['urls' => ['https://firma.test']]]);
        $broken = ProspectSource::query()->create(['key' => 'gol', 'name' => 'Incomplet', 'type' => 'website', 'config' => []]);

        $this->actingAs($this->userWithRole('b2b-agent'));
        Livewire::test(ListProspectSources::class)
            ->assertCanSeeTableRecords([$valid, $broken])
            ->assertTableActionHidden('toggle', $valid);

        $this->actingAs($this->userWithRole('admin'));
        Livewire::test(ListProspectSources::class)->callTableAction('toggle', $broken);
        $this->assertFalse($broken->refresh()->is_enabled);

        Livewire::test(ListProspectSources::class)->callTableAction('toggle', $valid);
        $this->assertTrue($valid->refresh()->is_enabled);

        Livewire::test(ListProspectSources::class)->callTableAction('toggle', $valid);
        $this->assertFalse($valid->refresh()->is_enabled);
    }

    public function test_connection_test_fetches_through_the_safe_fetcher_and_saves_nothing(): void
    {
        $source = ProspectSource::query()->create([
            'key' => 'lista', 'name' => 'Listă membri', 'type' => 'directory',
            'config' => ['pages' => ['https://lista.test/membri'], 'mode' => 'selectors', 'item_selector' => '.member', 'name_selector' => 'h3', 'link_selector' => 'a'],
        ]);

        Http::fake([
            'lista.test/robots.txt' => Http::response("User-agent: *\nAllow: /\n", 200, ['Content-Type' => 'text/plain']),
            'lista.test/membri' => Http::response($this->fixture('directory.html'), 200, ['Content-Type' => 'text/html; charset=utf-8']),
        ]);

        $this->actingAs($this->userWithRole('b2b-agent'));
        Livewire::test(ListProspectSources::class)->callTableAction('test', $source)->assertNotified();

        Http::assertSent(fn ($request) => str_contains($request->url(), 'lista.test/membri'));
        $this->assertDatabaseCount('prospects', 0);
    }

    public function test_sources_are_denied_without_permission(): void
    {
        $this->actingAs($this->userWithRole('limited'));

        $this->get(ProspectSourceResource::getUrl('index'))->assertForbidden();
        $this->get(ProspectSourceResource::getUrl('create'))->assertForbidden();
        $this->get(ProspectingRunResource::getUrl('index'))->assertForbidden();
        $this->get(ProspectingSettingsPage::getUrl())->assertForbidden();
    }

    public function test_run_now_starts_one_run_and_queues_the_first_chunk(): void
    {
        Queue::fake();

        $this->actingAs($this->userWithRole('b2b-agent'));
        Livewire::test(ListProspectingRuns::class)->assertActionHidden('runNow');

        $this->actingAs($this->userWithRole('admin'));
        Livewire::test(ListProspectingRuns::class)->callAction('runNow');

        $run = ProspectingRun::query()->sole();
        $this->assertSame(RunTrigger::Manual, $run->trigger);
        $this->assertSame(RunStatus::Running, $run->status);
        Queue::assertPushed(RunProspectingChunk::class, fn (RunProspectingChunk $job) => $job->runId === $run->getKey());

        // A second click while the run is in progress does not start another one.
        Livewire::test(ListProspectingRuns::class)->callAction('runNow');
        $this->assertSame(1, ProspectingRun::query()->count());
        Queue::assertPushed(RunProspectingChunk::class, 1);
    }

    public function test_run_report_shows_counters_limits_and_log_and_runs_are_read_only(): void
    {
        $run = ProspectingRun::query()->create([
            'trigger' => 'cron', 'status' => 'completed', 'started_at' => now()->subHour(), 'finished_at' => now(),
            'stats' => ['created' => 7, 'scored' => 9, 'limits_hit' => ['http_requests']],
            'log' => "[01:00] Rulare pornită\n[01:02] Rulare încheiată",
        ]);

        $this->actingAs($this->userWithRole('b2b-agent'));

        Livewire::test(ListProspectingRuns::class)->assertCanSeeTableRecords([$run]);
        Livewire::test(ViewProspectingRun::class, ['record' => $run->getKey()])
            ->assertSee('Limita de cereri HTTP a fost atinsă.')
            ->assertSee('Rulare încheiată')
            ->assertSee('Prospecte noi');

        $this->assertFalse(ProspectingRunResource::canCreate());
        $this->assertFalse(ProspectingRunResource::canEdit($run));
        $this->assertFalse(ProspectingRunResource::canDelete($run));
    }

    public function test_settings_page_stores_targeting_limits_and_weights(): void
    {
        $this->actingAs($this->userWithRole('b2b-agent'));
        $this->assertFalse(ProspectingSettingsPage::canAccess());

        $this->actingAs($this->userWithRole('admin'));

        Livewire::test(ProspectingSettingsPage::class)
            ->assertFormSet(['prospecting_enabled' => false, 'target_localities' => ['Târgu Mureș'], 'run_interval_hours' => 48])
            ->fillForm([
                'prospecting_enabled' => true,
                'target_localities' => ['Târgu Mureș', 'Reghin'],
                'target_industries' => ['transport', 'courier'],
                'max_new_prospects_per_run' => 10,
                'score_weights' => ['industry' => 40, 'proximity' => 20, 'vehicle_evidence' => 10, 'service_fit' => 10, 'data_quality' => 10, 'recurring' => 10],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $settings = app(ProspectingSettings::class);
        $this->assertTrue($settings->enabled());
        $this->assertSame(['Târgu Mureș', 'Reghin'], $settings->list('target_localities'));
        $this->assertSame(['transport', 'courier'], $settings->list('target_industries'));
        $this->assertSame(10, $settings->int('max_new_prospects_per_run'));
        $this->assertSame(40, $settings->weights()['industry']);

        Livewire::test(ProspectingSettingsPage::class)
            ->fillForm(['max_runtime_seconds' => 500])
            ->call('save')
            ->assertHasFormErrors(['max_runtime_seconds']);
    }
}
