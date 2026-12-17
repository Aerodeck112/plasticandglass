<?php

namespace Tests\Feature\Growth;

use App\Enums\ContactEligibility;
use App\Enums\ProspectSourceType;
use App\Models\EmailSuppression;
use App\Models\Prospect;
use App\Models\ProspectSource;
use App\Services\Prospecting\Connectors\ConnectorRegistry;
use App\Services\Prospecting\Connectors\DirectoryConnector;
use App\Services\Prospecting\Connectors\JsonApiConnector;
use App\Services\Prospecting\Extraction\EmailClassifier;
use App\Services\Prospecting\Extraction\WebsiteExtractor;
use App\Services\Prospecting\Support\SimpleSelector;
use App\Services\Prospecting\WebsiteEnricher;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

class EnrichmentTest extends GrowthTestCase
{
    public function test_extractor_reads_company_facts_from_fixture_html(): void
    {
        $data = (new WebsiteExtractor(new EmailClassifier))->extract($this->fixture('company-home.html'), 'https://trans-exemplu.ro/', ['Târgu Mureș', 'Reghin']);

        $this->assertSame('Trans Exemplu SRL', $data['company_name']);
        $this->assertSame(['office@trans-exemplu.ro'], $data['emails']);
        $this->assertSame(1, $data['rejected_emails']); // ion.popescu@ – counted, never returned
        $this->assertSame(['0265123456', '0722123456'], $data['phones']);
        $this->assertSame(['Târgu Mureș'], $data['localities']);
        $this->assertContains($data['industry']['category'], ['transport', 'courier']);
        $this->assertArrayHasKey('transport', $data['industry']['matches']);

        $phrases = array_column($data['vehicle_evidence'], 'phrase');
        foreach (['flota', 'livrare', 'transport', 'curierat'] as $phrase) {
            $this->assertContains($phrase, $phrases);
        }
        $this->assertStringContainsString('flota proprie', $data['vehicle_evidence'][0]['snippet']);

        // nothing from <script>/<style>
        $this->assertStringNotContainsString('script.ro', json_encode($data));
        $this->assertStringNotContainsString('style.ro', json_encode($data));
    }

    public function test_contact_links_are_same_host_html_pages_only(): void
    {
        $extractor = new WebsiteExtractor(new EmailClassifier);
        $data = $extractor->extract($this->fixture('company-home.html'), 'https://trans-exemplu.ro/');

        $this->assertSame(
            ['https://trans-exemplu.ro/contact.html', 'https://trans-exemplu.ro/despre-noi'],
            $extractor->contactLinks($data['links'], 'https://trans-exemplu.ro/'),
        );
    }

    public function test_enricher_stores_facts_with_source_url_and_verification_time_and_never_personal_emails(): void
    {
        Http::fake([
            'https://trans-exemplu.ro/robots.txt' => Http::response("User-agent: *\nDisallow: /despre-noi\n", 200, ['Content-Type' => 'text/plain']),
            'https://trans-exemplu.ro/' => Http::response($this->fixture('company-home.html'), 200, ['Content-Type' => 'text/html; charset=UTF-8']),
            'https://trans-exemplu.ro/contact.html' => Http::response($this->fixture('company-contact.html'), 200, ['Content-Type' => 'text/html']),
        ]);

        $prospect = Prospect::factory()->create(['company_name' => 'trans-exemplu.ro', 'website' => 'https://trans-exemplu.ro/', 'locality' => null, 'source_key' => 'site']);

        $result = app(WebsiteEnricher::class)->enrich($prospect);
        $prospect->refresh();

        $this->assertTrue($result['ok']);
        $this->assertSame(2, $result['pages']); // /despre-noi is disallowed by robots.txt and silently skipped
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'despre-noi'));

        $this->assertSame('Trans Exemplu SRL', $prospect->company_name);
        $this->assertSame('office@trans-exemplu.ro', $prospect->general_email);
        $this->assertSame('0265123456', $prospect->phone);
        $this->assertSame('Târgu Mureș', $prospect->locality);
        $this->assertSame(ContactEligibility::EligibleB2bGeneric, $prospect->contact_eligibility);
        $this->assertNotNull($prospect->data_verified_at);
        $this->assertNotNull($prospect->industry_category);

        $json = json_encode($prospect->getAttributes(), JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('ion.popescu', $json);
        $this->assertStringNotContainsString('maria.ionescu', $json);

        $this->assertNotEmpty($prospect->evidence);
        foreach ($prospect->evidence as $item) {
            $this->assertNotEmpty($item['verified_at']);
            $this->assertArrayHasKey('source_url', $item);
        }

        $vehicle = array_values(array_filter($prospect->evidence, fn ($e) => $e['type'] === 'vehicle_usage'));
        $this->assertContains('flota', array_column($vehicle, 'label'));
        $this->assertContains('leasing', array_column($vehicle, 'label'));
        $this->assertSame('https://trans-exemplu.ro/contact.html', collect($vehicle)->firstWhere('label', 'leasing')['source_url']);
    }

    public function test_enricher_keeps_source_values_and_handles_only_personal_emails_and_suppression(): void
    {
        Http::fake([
            'https://a.example.com/robots.txt' => Http::response('', 404),
            'https://a.example.com/' => Http::response('<html><title>X</title><body>Scrie la ion.popescu@a.example.com</body></html>', 200, ['Content-Type' => 'text/html']),
            'https://b.example.com/robots.txt' => Http::response('', 404),
            'https://b.example.com/' => Http::response('<html><title>Y</title><body>contact@b.example.com</body></html>', 200, ['Content-Type' => 'text/html']),
            'https://c.example.com/robots.txt' => Http::response("User-agent: *\nDisallow: /\n", 200, ['Content-Type' => 'text/plain']),
        ]);

        $a = Prospect::factory()->create(['company_name' => 'Firma A SRL', 'website' => 'https://a.example.com/', 'phone' => '0744000000']);
        app(WebsiteEnricher::class)->enrich($a);
        $a->refresh();

        $this->assertSame('Firma A SRL', $a->company_name);
        $this->assertSame('0744000000', $a->phone);
        $this->assertNull($a->general_email);
        $this->assertSame(ContactEligibility::NeedsConsent, $a->contact_eligibility);

        EmailSuppression::suppress('CONTACT@b.example.com', 'manual');
        $b = Prospect::factory()->create(['company_name' => 'Firma B SRL', 'website' => 'https://b.example.com/']);
        app(WebsiteEnricher::class)->enrich($b);
        $this->assertSame(ContactEligibility::Blocked, $b->refresh()->contact_eligibility);

        $c = Prospect::factory()->create(['company_name' => 'Firma C SRL', 'website' => 'https://c.example.com/']);
        $result = app(WebsiteEnricher::class)->enrich($c);
        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('robots.txt', $result['message']);
        Http::assertNotSent(fn (Request $r) => $r->url() === 'https://c.example.com/');
    }

    public function test_simple_selector_to_xpath(): void
    {
        $this->assertSame('//li[contains(concat(" ", normalize-space(@class), " "), " member ")]', SimpleSelector::toXPath('li.member'));
        $this->assertSame('.//h3[contains(concat(" ", normalize-space(@class), " "), " name ")]//a', SimpleSelector::toXPath('h3.name a', true));
        $this->assertSame('//ul[@id="x"]/li[@data-id]', SimpleSelector::toXPath('ul#x > li[data-id]'));
        $this->assertNull(SimpleSelector::toXPath('li:nth-child(2)'));
        $this->assertNull(SimpleSelector::toXPath('a, b'));
        $this->assertNull(SimpleSelector::toXPath('//evil | //x'));
    }

    public function test_directory_connector_parses_admin_supplied_list_pages_and_obeys_robots(): void
    {
        Http::fake([
            'https://camera.example.org/robots.txt' => Http::response("User-agent: *\nDisallow: /privat/\n", 200, ['Content-Type' => 'text/plain']),
            'https://camera.example.org/membri' => Http::response($this->fixture('directory.html'), 200, ['Content-Type' => 'text/html']),
        ]);

        $source = ProspectSource::factory()->create(['key' => 'camera', 'type' => ProspectSourceType::Directory, 'is_enabled' => true, 'config' => [
            'pages' => ['https://camera.example.org/membri', 'https://camera.example.org/privat/lista'],
            'mode' => 'selectors', 'item_selector' => 'li.member', 'name_selector' => 'h3.name', 'locality_selector' => '.city',
            'default_county' => 'Mureș',
        ]]);

        $connector = app(ConnectorRegistry::class)->for(ProspectSourceType::Directory);
        $this->assertInstanceOf(DirectoryConnector::class, $connector);
        $this->assertSame([], $connector->validateConfig($source->config));

        $batch = $connector->discover($source, null, 50);

        $this->assertCount(3, $batch->candidates);
        $this->assertSame('Alfa Transport SRL', $batch->candidates[0]->get('company_name'));
        $this->assertSame('https://www.alfa-transport.example.com/', $batch->candidates[0]->get('website'));
        $this->assertSame('Târgu Mureș', $batch->candidates[0]->get('locality'));
        $this->assertNull($batch->candidates[1]->get('website')); // internal detail link is not the company website
        $this->assertSame('Gama Rent & Car', $batch->candidates[2]->get('company_name'));
        $this->assertSame('https://camera.example.org/membri', $batch->candidates[0]->sourceUrl);
        $this->assertSame(['page' => 1], $batch->nextCursor);

        $second = $connector->discover($source, $batch->nextCursor, 50);
        $this->assertSame([], $second->candidates);
        $this->assertStringContainsString('robots.txt', $second->messages[0]);
        $this->assertNull($second->nextCursor);
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), '/privat/'));

        // regex mode
        $rows = $connector->parse($this->fixture('directory.html'), 'https://camera.example.org/membri', [
            'mode' => 'regex', 'item_regex' => '#<li class="member[^"]*"><h3 class="name">(?:<a href="(?<link>[^"]+)">)?(?<name>[^<]+)#',
        ]);
        $this->assertCount(3, $rows);
        $this->assertSame('https://camera.example.org/membri/beta-logistic', $rows[1]['link']);

        $this->assertNotEmpty($connector->validateConfig(['pages' => ['https://x.example.org'], 'mode' => 'regex', 'item_regex' => '#(unclosed#']));
        $this->assertNotEmpty($connector->validateConfig(['pages' => [], 'item_selector' => 'li', 'name_selector' => 'a']));
        $this->assertNotEmpty($connector->validateConfig(['pages' => ['https://x.example.org'], 'item_selector' => 'li:hover', 'name_selector' => 'a']));
    }

    public function test_json_api_connector_maps_fields_paginates_and_sends_the_encrypted_auth_header(): void
    {
        Http::fake([
            'https://api.furnizor.example.com/v1/companies?judet=MS&page=1' => Http::response(['data' => [
                ['denumire' => 'Delta Curier SRL', 'fiscal' => ['cui' => 'RO 123456'], 'web' => 'delta-curier.example.com', 'mail' => 'office@delta-curier.example.com', 'oras' => 'Târgu Mureș'],
                ['denumire' => 'Epsilon Rent SRL', 'mail' => 'andrei.pop@epsilon.example.com'],
                ['fara_nume' => true],
            ]], 200),
            'https://api.furnizor.example.com/v1/companies?judet=MS&page=2' => Http::response(['data' => []], 200),
        ]);

        $source = ProspectSource::factory()->create(['key' => 'api-furnizor', 'type' => ProspectSourceType::Api, 'config' => [
            'endpoint' => 'https://api.furnizor.example.com/v1/companies',
            'query' => ['judet' => 'MS'],
            'auth_header_name' => 'X-Api-Key',
            'auth_header_value' => JsonApiConnector::encryptSecret('cheie-secreta'),
            'items_path' => 'data',
            'mapping' => ['company_name' => 'denumire', 'cui' => 'fiscal.cui', 'website' => 'web', 'general_email' => 'mail', 'locality' => 'oras', 'ignored_field' => 'x'],
            'pagination' => ['type' => 'page', 'param' => 'page', 'start' => 1, 'max_pages' => 3],
        ]]);

        $this->assertStringNotContainsString('cheie-secreta', json_encode($source->fresh()->config));

        $connector = app(ConnectorRegistry::class)->for(ProspectSourceType::Api);
        $batch = $connector->discover($source, null, 50);

        $this->assertCount(2, $batch->candidates);
        $this->assertSame('RO 123456', $batch->candidates[0]->get('cui'));
        $this->assertSame('https://api.furnizor.example.com/v1/companies', $batch->candidates[0]->sourceUrl);
        $this->assertSame(['index' => 1], $batch->nextCursor);
        Http::assertSent(fn (Request $r) => $r->hasHeader('X-Api-Key', 'cheie-secreta'));

        $this->assertNull($connector->discover($source, $batch->nextCursor, 50)->nextCursor);

        // not configured → nothing is called
        Http::fake();
        $empty = ProspectSource::factory()->create(['key' => 'api-gol', 'type' => ProspectSourceType::Api, 'config' => []]);
        $this->assertSame([], $connector->discover($empty, null, 10)->candidates);
        $this->assertFalse($connector->test($empty)->ok);
        $this->assertNotEmpty($connector->validateConfig(['endpoint' => 'http://insecure.example.com', 'mapping' => ['company_name' => 'n']]));
    }

    public function test_api_endpoint_pointing_to_an_internal_address_is_refused(): void
    {
        Http::fake();
        $this->dns['metadata.example.com'] = ['169.254.169.254'];

        $source = ProspectSource::factory()->create(['key' => 'api-ssrf', 'type' => ProspectSourceType::Api, 'config' => [
            'endpoint' => 'https://metadata.example.com/latest', 'mapping' => ['company_name' => 'name'],
        ]]);

        $result = app(ConnectorRegistry::class)->for(ProspectSourceType::Api)->test($source);

        $this->assertFalse($result->ok);
        Http::assertNothingSent();
    }
}
