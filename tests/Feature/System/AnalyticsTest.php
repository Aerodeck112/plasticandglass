<?php

namespace Tests\Feature\System;

use App\Filament\Pages\System\AnalyticsDashboard;
use App\Models\AnalyticsEvent;
use App\Models\Lead;
use App\Models\Quote;
use App\Services\Analytics\AnalyticsReport;
use App\Services\Analytics\EventRecorder;
use App\Support\Settings;
use Illuminate\Http\Request;
use Livewire\Livewire;

class AnalyticsTest extends SystemTestCase
{
    protected function recorder(array $server = [], string $uri = '/servicii/parbrize?utm_source=google&utm_medium=cpc&utm_campaign=iarna&email=ana@example.test'): EventRecorder
    {
        return new EventRecorder(Request::create($uri, 'GET', [], [], [], $server + [
            'REMOTE_ADDR' => '203.0.113.10',
            'HTTP_USER_AGENT' => 'Mozilla/5.0 (Windows NT 10.0) Chrome/120.0 Safari/537.36',
        ]));
    }

    public function test_event_is_recorded_without_any_personal_data(): void
    {
        $event = $this->recorder()->record('Form Submit', [
            'form' => 'contact',
            'step' => 2,
            'email' => 'ana@example.test',
            'customer_name' => 'Ana Popescu',
            'telefon' => '0722 123 456',
            'plate' => 'B 123 ABC',
            'note' => 'sunați-mă la 0722123456',
            'car' => 'B-12-XYZ',
            'vin_hint' => 'WVWZZZ1JZXW000001',
            'label' => 'scrie la ana@example.test',
            'nested' => ['email' => 'ana@example.test'],
            'has_photos' => true,
        ]);

        $this->assertNotNull($event);
        $event->refresh();
        $this->assertSame('form_submit', $event->name);
        $this->assertSame('/servicii/parbrize', $event->path);
        $this->assertSame('google', $event->source);
        $this->assertSame('cpc', $event->medium);
        $this->assertSame('iarna', $event->campaign);
        $this->assertSame(['form' => 'contact', 'step' => 2, 'has_photos' => true], $event->meta);

        // Nothing personal anywhere in the stored row – including the IP and user agent.
        $raw = json_encode($event->getAttributes(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        foreach (['ana@example.test', 'Ana Popescu', '0722', 'ABC', 'XYZ', 'WVWZZZ', '203.0.113.10', 'Mozilla'] as $needle) {
            $this->assertStringNotContainsString($needle, $raw);
        }

        $this->assertSame(64, strlen($event->session_hash));
    }

    public function test_visitor_hash_is_stable_within_a_day_and_rotates_daily(): void
    {
        $a = $this->recorder()->record('page_view');
        $b = $this->recorder()->record('page_view');
        $other = $this->recorder(['REMOTE_ADDR' => '203.0.113.11'])->record('page_view');

        $this->assertSame($a->session_hash, $b->session_hash);
        $this->assertNotSame($a->session_hash, $other->session_hash);

        $this->travel(1)->days();
        $tomorrow = $this->recorder()->record('page_view');
        $this->assertNotSame($a->session_hash, $tomorrow->session_hash);
    }

    public function test_tokens_and_personal_segments_are_removed_from_paths(): void
    {
        $event = $this->recorder([], '/portal/'.str_repeat('a1B2', 10).'/documente')->record('page_view');
        $this->assertSame('/portal/…/documente', $event->path);

        $event = $this->recorder()->record('page_view', ['path' => '/cauta/ana@example.test?x=1', 'utm_source' => 'ana@example.test']);
        $this->assertSame('/cauta/…', $event->path);
        $this->assertNull($event->source);
    }

    public function test_bots_and_disabled_tracking_record_nothing(): void
    {
        $this->assertNull($this->recorder(['HTTP_USER_AGENT' => 'Mozilla/5.0 (compatible; Googlebot/2.1)'])->record('page_view'));

        app(Settings::class)->set('analytics.internal_enabled', false);
        $this->assertNull($this->recorder()->record('page_view'));

        $this->assertSame(0, AnalyticsEvent::query()->count());
    }

    public function test_sanitizer_rules(): void
    {
        $recorder = new EventRecorder;

        foreach (['email', 'contact_email', 'phone', 'telefon', 'nume', 'first_name', 'plate', 'vin', 'adresa', 'message', 'ip'] as $key) {
            $this->assertTrue($recorder->isBlockedKey($key), $key);
        }

        foreach (['form', 'form_name', 'step', 'service', 'button', 'position', 'variant'] as $key) {
            $this->assertFalse($recorder->isBlockedKey($key), $key);
        }

        foreach (['ana@example.test', '+40 722 123 456', '0722123456', 'B 123 ABC', 'CJ-12-XYZ', 'WVWZZZ1JZXW000001', '1900101123456'] as $value) {
            $this->assertTrue($recorder->looksPersonal($value), $value);
        }

        foreach (['contact', 'parbrize', 'pas 2', 'hero', '2026'] as $value) {
            $this->assertFalse($recorder->looksPersonal($value), $value);
        }
    }

    public function test_report_aggregates_events_sources_and_funnel(): void
    {
        $recorder = $this->recorder();
        $recorder->record('page_view', ['path' => '/']);
        $recorder->record('page_view', ['path' => '/servicii']);
        $recorder->record('form_start', ['form' => 'contact']);
        $recorder->record('form_submit', ['form' => 'contact']);
        $this->recorder(['REMOTE_ADDR' => '203.0.113.99'])->record('page_view', ['path' => '/contact']);

        $withQuote = Lead::factory()->create(['utm_source' => 'google', 'utm_medium' => 'cpc', 'utm_campaign' => 'iarna', 'landing_page' => 'https://example.test/servicii?x=1']);
        Lead::factory()->create(['utm_source' => 'google', 'utm_medium' => 'cpc', 'utm_campaign' => 'iarna']);
        Lead::factory()->create(['utm_source' => null]);
        Quote::factory()->create(['lead_id' => $withQuote->id, 'status' => \App\Enums\QuoteStatus::Accepted, 'accepted_at' => now()]);

        $report = AnalyticsReport::between(now()->subDays(6), now());

        $totals = $report->totals();
        $this->assertSame(5, $totals['events']);
        $this->assertSame(3, $totals['page_views']);
        $this->assertSame(2, $totals['visitors']);
        $this->assertSame(3, $totals['leads']);
        $this->assertSame(1, $totals['quotes']);
        $this->assertSame(1, $totals['accepted_quotes']);

        $this->assertEqualsCanonicalizing(['/', '/contact'], array_column($report->topLandingPages(), 'path')); // first page of each visitor
        $this->assertContains('/servicii', array_column($report->topPages(), 'path'));

        $utm = $report->utmAttribution();
        $this->assertCount(1, $utm);
        $this->assertSame(['google', 'cpc', 'iarna', 2, 1, 1], [$utm[0]['utm_source'], $utm[0]['utm_medium'], $utm[0]['utm_campaign'], $utm[0]['leads'], $utm[0]['with_quote'], $utm[0]['accepted']]);

        $this->assertSame('/servicii', $report->leadLandingPages()[0]['path']);

        $funnel = collect($report->funnel())->keyBy('key');
        $this->assertSame(1, $funnel['form_start']['total']);
        $this->assertSame(1, $funnel['form_submit']['total']);
        $this->assertSame(3, $funnel['leads']['total']);
        $this->assertSame(1, $funnel['with_quote']['total']);
        $this->assertSame(1, $funnel['accepted']['total']);

        // Outside the range → nothing.
        $this->assertSame(0, AnalyticsReport::between(now()->subDays(30), now()->subDays(20))->totals()['events']);
        $this->assertNotEmpty($report->overTime()['rows']);
    }

    public function test_dashboard_renders_real_numbers_and_is_permission_gated(): void
    {
        $this->recorder()->record('page_view', ['path' => '/pagina-de-test']);
        Lead::factory()->create(['utm_source' => 'newsletter', 'utm_medium' => 'email', 'utm_campaign' => 'campanie-x']);

        $this->actingAs($this->userWithRole('marketing')); // analytics.view
        $this->get(AnalyticsDashboard::getUrl())->assertOk();

        Livewire::test(AnalyticsDashboard::class)
            ->assertOk()
            ->assertSee('/pagina-de-test')
            ->assertSee('campanie-x')
            ->assertSee('Pâlnie de conversie')
            ->assertDontSee('system.analytics.')
            ->call('preset', 7)
            ->assertSet('range.from', fn ($value): bool => str_starts_with((string) $value, now()->subDays(6)->format('Y-m-d')))
            ->assertSee('/pagina-de-test');

        $this->actingAs($this->limited);
        $this->assertFalse(AnalyticsDashboard::canAccess());
        Livewire::test(AnalyticsDashboard::class)->assertForbidden();
        $this->get(AnalyticsDashboard::getUrl())->assertForbidden();
    }

    public function test_dashboard_shows_an_honest_empty_state(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(AnalyticsDashboard::class)->assertOk()->assertSee(__('system.analytics.empty'));
    }
}
