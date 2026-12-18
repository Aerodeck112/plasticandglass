<?php

namespace Tests\Feature\Growth;

use App\Filament\Pages\Growth\EmailMarketingSettingsPage;
use App\Filament\Pages\Growth\ProspectingSettingsPage;
use App\Filament\Resources\Growth\EmailCampaignResource;
use App\Filament\Resources\Growth\EmailContacts\EmailContactResource;
use App\Filament\Resources\Growth\EmailLists\EmailListResource;
use App\Filament\Resources\Growth\EmailSuppressions\EmailSuppressionResource;
use App\Filament\Resources\Growth\EmailTemplates\EmailTemplateResource;
use App\Filament\Resources\Growth\ProspectingRuns\ProspectingRunResource;
use App\Filament\Resources\Growth\Prospects\ProspectResource;
use App\Filament\Resources\Growth\ProspectSources\ProspectSourceResource;
use App\Models\EmailTemplate;
use App\Models\Prospect;
use App\Models\ProspectingRun;
use App\Models\ProspectSource;
use App\Services\Prospecting\ProspectScorer;

class GrowthPagesRenderTest extends EmailMarketingTestCase
{
    public function test_every_growth_screen_renders_for_an_admin(): void
    {
        $prospect = Prospect::query()->create([
            'company_name' => 'Transport Exemplu SRL', 'website' => 'https://transport-exemplu.test', 'industry_category' => 'transport',
            'locality' => 'Târgu Mureș', 'source_key' => 'manual', 'source_url' => 'https://transport-exemplu.test', 'data_verified_at' => now(),
            'evidence' => [['type' => 'source', 'label' => 'Sursa datelor', 'value' => 'manual', 'source_url' => 'https://transport-exemplu.test', 'verified_at' => now()->toIso8601String()]],
        ]);
        app(ProspectScorer::class)->apply($prospect);

        $source = ProspectSource::query()->create(['key' => 'api', 'name' => 'API', 'type' => 'api', 'config' => ['endpoint' => 'https://api.test/x', 'mapping' => ['company_name' => 'name']]]);
        $run = ProspectingRun::query()->create(['trigger' => 'manual', 'status' => 'completed', 'started_at' => now(), 'finished_at' => now(), 'stats' => ['created' => 1], 'log' => 'ok']);
        $template = EmailTemplate::query()->create(['name' => 'T', 'type' => 'marketing', 'subject' => 'S', 'html' => '<p>x</p>']);
        $this->contact();
        $campaign = $this->campaign();

        $this->actingAs($this->userWithRole('admin'));

        foreach ([
            ProspectResource::getUrl('index'), ProspectResource::getUrl('create'), ProspectResource::getUrl('import'),
            ProspectResource::getUrl('view', ['record' => $prospect]), ProspectResource::getUrl('edit', ['record' => $prospect]),
            ProspectSourceResource::getUrl('index'), ProspectSourceResource::getUrl('create'), ProspectSourceResource::getUrl('edit', ['record' => $source]),
            ProspectingRunResource::getUrl('index'), ProspectingRunResource::getUrl('view', ['record' => $run]),
            ProspectingSettingsPage::getUrl(), EmailMarketingSettingsPage::getUrl(),
            EmailCampaignResource::getUrl('index'), EmailCampaignResource::getUrl('create'),
            EmailCampaignResource::getUrl('view', ['record' => $campaign]), EmailCampaignResource::getUrl('edit', ['record' => $campaign]),
            EmailListResource::getUrl('index'), EmailContactResource::getUrl('index'),
            EmailTemplateResource::getUrl('index'), EmailTemplateResource::getUrl('create'), EmailTemplateResource::getUrl('edit', ['record' => $template]),
            EmailSuppressionResource::getUrl('index'),
        ] as $url) {
            $this->get($url)->assertOk();
        }

        $this->get(ProspectResource::getUrl('view', ['record' => $prospect]))
            ->assertSee('Relevanța domeniului')
            ->assertSee('Dovezi și surse');
    }
}
