<?php

namespace Tests\Feature\Growth;

use App\Enums\ContactEligibility;
use App\Enums\CustomerType;
use App\Models\Customer;
use App\Models\Prospect;
use App\Models\Service;
use App\Services\Prospecting\CsvProspectImporter;
use App\Services\Prospecting\ProposalGenerator;
use App\Services\Prospecting\ProspectCandidate;
use App\Services\Prospecting\ProspectDeduplicator;
use App\Services\Prospecting\ProspectingSettings;
use App\Services\Prospecting\ProspectRecorder;
use App\Services\Prospecting\ProspectScorer;
use App\Services\Prospecting\Support\AiGateway;
use App\Services\Prospecting\Support\TextNormalizer;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

class ScoringAndDedupeTest extends GrowthTestCase
{
    protected function candidate(array $data): ProspectCandidate
    {
        return new ProspectCandidate($data, 'test', 'https://sursa.example.com/lista');
    }

    public function test_normalisers(): void
    {
        $this->assertSame('trans exemplu', TextNormalizer::companyKey('S.C. Trans Exemplu S.R.L.'));
        $this->assertSame('trans exemplu', TextNormalizer::companyKey('TRANS-EXEMPLU SRL'));
        $this->assertSame('targu mures', TextNormalizer::localityKey('Tg. Mureș'));
        $this->assertSame('targu mures', TextNormalizer::localityKey('Municipiul Târgu-Mureș'));
        $this->assertSame('123456', TextNormalizer::cuiDigits('RO 0123456'));
    }

    public function test_duplicates_are_found_by_cui_domain_email_and_fuzzy_name_in_same_locality(): void
    {
        $existing = Prospect::factory()->create([
            'company_name' => 'Trans Exemplu SRL', 'cui' => '123456', 'website' => 'https://www.trans-exemplu.ro', 'locality' => 'Târgu Mureș', 'general_email' => 'office@trans-exemplu.ro',
        ]);
        $dedupe = app(ProspectDeduplicator::class);

        $this->assertSame('cui', $dedupe->findDuplicate($this->candidate(['company_name' => 'Altceva', 'cui' => 'RO123456']))['reason']);
        $this->assertSame('domain', $dedupe->findDuplicate($this->candidate(['company_name' => 'Altceva', 'website' => 'http://trans-exemplu.ro/contact']))['reason']);
        $this->assertSame('email', $dedupe->findDuplicate($this->candidate(['company_name' => 'Altceva', 'general_email' => 'OFFICE@trans-exemplu.ro']))['reason']);
        $this->assertSame('name', $dedupe->findDuplicate($this->candidate(['company_name' => 'SC TRANS EXEMPLU S.R.L.', 'locality' => 'Tg. Mureș']))['reason']);
        $this->assertSame('name', $dedupe->findDuplicate($this->candidate(['company_name' => 'Trans Exemplu', 'locality' => null]))['reason']);
        $this->assertSame('name', $dedupe->findDuplicate($this->candidate(['company_name' => 'Trans Exemplul SRL', 'locality' => 'Târgu Mureș']))['reason']); // fuzzy
        $this->assertSame($existing->id, $dedupe->findDuplicate($this->candidate(['company_name' => 'Trans Exemplu SRL', 'locality' => 'Târgu Mureș']))['id']);

        // Same name in another locality, or merely similar without locality, is NOT a duplicate.
        $this->assertNull($dedupe->findDuplicate($this->candidate(['company_name' => 'Trans Exemplu SRL', 'locality' => 'Cluj-Napoca'])));
        $this->assertNull($dedupe->findDuplicate($this->candidate(['company_name' => 'Trans Exemplul SRL'])));
        $this->assertNull($dedupe->findDuplicate($this->candidate(['company_name' => 'Cu totul alta firma SRL', 'locality' => 'Târgu Mureș'])));
    }

    public function test_existing_customers_are_duplicates_too(): void
    {
        $byCui = Customer::factory()->create(['type' => CustomerType::Company, 'company_name' => 'Client Unu SRL', 'cui' => 'RO998877', 'city' => 'Reghin']);
        $byMail = Customer::factory()->create(['type' => CustomerType::Company, 'company_name' => 'Client Doi SRL', 'email' => 'office@client-doi.ro']);
        $dedupe = app(ProspectDeduplicator::class);

        $this->assertSame(['type' => 'customer', 'id' => $byCui->id, 'reason' => 'cui'], $dedupe->findDuplicate($this->candidate(['company_name' => 'X', 'cui' => '998877'])));
        $this->assertSame('customer', $dedupe->findDuplicate($this->candidate(['company_name' => 'X', 'website' => 'https://client-doi.ro']))['type']);
        $this->assertSame($byMail->id, $dedupe->findDuplicate($this->candidate(['company_name' => 'X', 'general_email' => 'office@client-doi.ro']))['id']);
        $this->assertSame('name', $dedupe->findDuplicate($this->candidate(['company_name' => 'S.C. Client Unu S.R.L.', 'locality' => 'Reghin']))['reason']);

        $result = app(ProspectRecorder::class)->record($this->candidate(['company_name' => 'Client Unu SRL', 'locality' => 'Reghin']));
        $this->assertNull($result['prospect']);
        $this->assertSame('customer', $result['duplicate']['type']);
        $this->assertSame(0, Prospect::query()->count());
    }

    public function test_recorder_drops_personal_emails_and_stores_source_and_verification(): void
    {
        $recorder = app(ProspectRecorder::class);

        $generic = $recorder->record($this->candidate(['company_name' => 'Firma Unu SRL', 'general_email' => 'Office@firma-unu.ro', 'cui' => 'RO 0012345', 'website' => 'firma-unu.ro', 'industry' => 'Transport marfă']))['prospect'];
        $this->assertSame('office@firma-unu.ro', $generic->general_email);
        $this->assertSame(ContactEligibility::EligibleB2bGeneric, $generic->contact_eligibility);
        $this->assertSame('12345', $generic->cui);
        $this->assertSame('https://firma-unu.ro', $generic->website);
        $this->assertSame('transport', $generic->industry_category);
        $this->assertSame('https://sursa.example.com/lista', $generic->source_url);
        $this->assertNotNull($generic->data_verified_at);
        $this->assertSame('source', $generic->evidence[0]['type']);

        $personal = $recorder->record($this->candidate(['company_name' => 'Firma Doi SRL', 'general_email' => 'ion.popescu@firma-doi.ro']));
        $this->assertTrue($personal['dropped_email']);
        $this->assertNull($personal['prospect']->general_email);
        $this->assertSame(ContactEligibility::NeedsConsent, $personal['prospect']->contact_eligibility);

        $none = $recorder->record($this->candidate(['company_name' => 'Firma Trei SRL']))['prospect'];
        $this->assertSame(ContactEligibility::Unknown, $none->contact_eligibility);

        $this->assertNull($recorder->record($this->candidate(['company_name' => '  ']))['prospect']);
    }

    public function test_csv_import_maps_validates_previews_and_dedupes(): void
    {
        $csv = "Denumire;CUI;Site;E-mail;Localitate;Telefon\n"
            ."Alfa Transport SRL;RO111;alfa.example.com;office@alfa.example.com;Târgu Mureș;0265111222\n"
            .";RO222;;;;\n"
            ."Beta SRL;;;email-gresit;;\n"
            ."Gama Curier SRL;;;ion.pop@gama.example.com;Reghin;\n"
            ."ALFA TRANSPORT S.R.L.;;;;Târgu Mureș;\n";

        $importer = app(CsvProspectImporter::class);
        $mapping = $importer->guessMapping(['Denumire', 'CUI', 'Site', 'E-mail', 'Localitate', 'Telefon']);

        $this->assertEquals(['company_name' => 'Denumire', 'cui' => 'CUI', 'website' => 'Site', 'general_email' => 'E-mail', 'locality' => 'Localitate', 'phone' => 'Telefon'],
            array_filter($mapping));

        $preview = $importer->preview($csv, $mapping);
        $this->assertSame(3, $preview['valid']);
        $this->assertSame(2, $preview['invalid']);
        $this->assertSame(3, $preview['rows'][1]['line']);
        $this->assertNotEmpty($preview['rows'][1]['errors']);
        $this->assertSame(0, Prospect::query()->count()); // preview writes nothing

        $stats = $importer->import($csv, $mapping, 'csv');
        $this->assertSame(['created' => 2, 'duplicates' => 1, 'invalid' => 2, 'dropped_emails' => 1], $stats);
        $this->assertNull(Prospect::query()->where('company_name', 'Gama Curier SRL')->value('general_email'));
    }

    public function test_score_is_deterministic_explained_and_bounded(): void
    {
        Service::factory()->create(['title' => 'Parbrize (reparare și înlocuire)', 'is_published' => true]);
        Service::factory()->create(['title' => 'Tinichigerie', 'is_published' => true]);
        Service::factory()->create(['title' => 'Vopsitorie Auto', 'is_published' => true]);
        Service::factory()->create(['title' => 'Serviciu nepublicat parbriz', 'is_published' => false]);

        $prospect = Prospect::factory()->create([
            'company_name' => 'Trans Exemplu SRL', 'industry_category' => 'transport', 'locality' => 'Tg. Mureș', 'county' => 'Mureș',
            'website' => 'https://trans-exemplu.ro', 'general_email' => 'office@trans-exemplu.ro', 'phone' => '0265123456', 'cui' => '123',
            'source_url' => 'https://trans-exemplu.ro', 'data_verified_at' => now(), 'contact_eligibility' => ContactEligibility::EligibleB2bGeneric,
            'evidence' => [
                ['type' => 'vehicle_usage', 'label' => 'flota', 'value' => '…flota proprie…', 'source_url' => 'https://trans-exemplu.ro/', 'verified_at' => now()->toIso8601String()],
                ['type' => 'vehicle_usage', 'label' => 'livrare', 'value' => '…livrare…', 'source_url' => 'https://trans-exemplu.ro/', 'verified_at' => now()->toIso8601String()],
                ['type' => 'vehicle_usage', 'label' => 'transport', 'value' => '…', 'source_url' => 'https://trans-exemplu.ro/', 'verified_at' => now()->toIso8601String()],
                ['type' => 'industry', 'label' => 'Transport', 'value' => 'transport marfa', 'source_url' => 'https://trans-exemplu.ro/', 'verified_at' => now()->toIso8601String()],
            ],
        ]);

        $scorer = app(ProspectScorer::class);
        $first = $scorer->score($prospect);
        $second = $scorer->score($prospect->fresh());

        $this->assertSame($first, $second);
        $this->assertSame(100, $first['score']);
        $this->assertSame(ProspectScorer::CRITERIA, array_keys($first['breakdown']));
        $this->assertSame(100, array_sum(array_column($first['breakdown'], 'max')));
        $this->assertSame($first['score'], array_sum(array_column($first['breakdown'], 'points')));
        $this->assertSame('Relevanța domeniului', $first['breakdown']['industry']['label']);
        $this->assertStringContainsString('transport marfa', $first['breakdown']['industry']['explanation']);
        $this->assertStringContainsString('flota, livrare, transport', $first['breakdown']['vehicle_evidence']['explanation']);
        $this->assertStringContainsString('https://trans-exemplu.ro/', $first['breakdown']['vehicle_evidence']['explanation']);
        $this->assertStringContainsString('Tg. Mureș', $first['breakdown']['proximity']['explanation']);
        $this->assertCount(3, $first['relevant_services']);
        $this->assertNotContains('Serviciu nepublicat parbriz', array_column($first['relevant_services'], 'title'));
        $this->assertStringContainsString('100', $first['opportunity_reason']);

        $scorer->apply($prospect);
        $this->assertSame(100, $prospect->fresh()->score);
        $this->assertSame($first['breakdown'], $prospect->fresh()->score_breakdown);
    }

    public function test_score_of_an_unknown_company_is_low_and_nothing_is_assumed(): void
    {
        $prospect = Prospect::factory()->create(['company_name' => 'Necunoscut SRL', 'locality' => null, 'source_url' => null]);
        $result = app(ProspectScorer::class)->score($prospect);

        $this->assertSame(0, $result['score']);
        $this->assertSame([], $result['relevant_services']);
        $this->assertStringContainsString('Nu există dovezi', $result['breakdown']['vehicle_evidence']['explanation']);

        // industry known but no verified evidence → partial, explicitly explained as an assumption of the declared industry
        $prospect->industry_category = 'rent_a_car';
        $partial = app(ProspectScorer::class)->score($prospect);
        $this->assertSame(10, $partial['breakdown']['vehicle_evidence']['points']);
        $this->assertStringContainsString('Nu există dovezi verificate', $partial['breakdown']['vehicle_evidence']['explanation']);

        // county tiers
        $prospect->county = 'Mureș';
        $this->assertSame(15, app(ProspectScorer::class)->score($prospect)['breakdown']['proximity']['points']);
        $prospect->county = 'Harghita';
        $this->assertSame(8, app(ProspectScorer::class)->score($prospect)['breakdown']['proximity']['points']);
        $prospect->county = 'Constanța';
        $this->assertSame(0, app(ProspectScorer::class)->score($prospect)['breakdown']['proximity']['points']);
    }

    public function test_weights_are_configurable_and_always_normalised_to_100(): void
    {
        settings()->set('b2b.score_weights', ['industry' => 3, 'proximity' => 3, 'vehicle_evidence' => 3, 'service_fit' => 0, 'data_quality' => 0, 'recurring' => 0, 'bogus' => 50]);
        app()->forgetInstance(ProspectingSettings::class);

        $max = app(ProspectScorer::class)->maxima();

        $this->assertSame(100, array_sum($max));
        $this->assertSame(['industry' => 34, 'proximity' => 33, 'vehicle_evidence' => 33, 'service_fit' => 0, 'data_quality' => 0, 'recurring' => 0], $max);

        settings()->set('b2b.score_weights', ['industry' => 0, 'proximity' => 0, 'vehicle_evidence' => 0, 'service_fit' => 0, 'data_quality' => 0, 'recurring' => 0]);
        $this->assertSame(ProspectingSettings::DEFAULT_WEIGHTS, app(ProspectScorer::class)->maxima());
    }

    public function test_template_proposal_uses_only_known_facts_is_stored_as_draft_and_never_sends(): void
    {
        Queue::fake();
        settings()->set('company.name', 'Plastic and Glass');

        $prospect = Prospect::factory()->create([
            'company_name' => 'Trans Exemplu SRL', 'industry_category' => 'transport', 'locality' => 'Târgu Mureș',
            'relevant_services' => [['id' => 1, 'title' => 'Parbrize', 'slug' => 'parbrize', 'matched' => ['parbriz']]],
        ]);

        $result = app(ProposalGenerator::class)->generate($prospect);
        $prospect->refresh();

        $this->assertSame('template', $result['via']);
        $this->assertFalse($result['ai_attempted']);
        $this->assertStringContainsString('Trans Exemplu SRL', $prospect->proposal_subject);
        $this->assertStringContainsString('- Parbrize', $prospect->proposal_draft);
        $this->assertStringContainsString('Plastic and Glass', $prospect->proposal_draft);
        $this->assertStringNotContainsString('Telefon:', $prospect->proposal_draft); // company phone is not set → not invented
        $this->assertDoesNotMatchRegularExpression('/\d+\s*(de\s+)?(autovehicule|mașini|vehicule)/iu', $prospect->proposal_draft); // no fleet size
        $this->assertSame('new', $prospect->status->value);

        Mail::assertNothingSent();
        Mail::assertNothingQueued();
        Queue::assertNothingPushed();
    }

    public function test_ai_proposal_prompt_contains_only_verified_facts_and_falls_back_on_bad_output(): void
    {
        $fake = new class extends AiGateway
        {
            public array $calls = [];

            public string $reply = "SUBIECT: Colaborare service auto\nMESAJ:\nBună ziua,\n\nVă propunem o colaborare pentru întreținerea autovehiculelor companiei dumneavoastră.";

            public function isConfigured(): bool
            {
                return true;
            }

            public function generate(string $feature, string $system, string $user, array $options = []): array
            {
                $this->calls[] = compact('feature', 'system', 'user');

                return ['ok' => true, 'text' => $this->reply, 'error' => null, 'cost' => 0.0123];
            }
        };
        $this->app->instance(AiGateway::class, $fake);

        $prospect = Prospect::factory()->create([
            'company_name' => 'Rent Exemplu SRL', 'industry_category' => 'rent_a_car', 'locality' => 'Reghin',
            'general_email' => 'office@rent.example.com', 'phone' => '0744111222', 'notes' => 'notă internă confidențială',
            'evidence' => [['type' => 'vehicle_usage', 'label' => 'rent a car', 'value' => '…', 'source_url' => 'https://rent.example.com', 'verified_at' => now()->toIso8601String()]],
        ]);

        $result = app(ProposalGenerator::class)->generate($prospect);

        $this->assertSame('ai', $result['via']);
        $this->assertSame(0.0123, $result['cost']);
        $this->assertSame('Colaborare service auto', $prospect->fresh()->proposal_subject);
        $this->assertSame('b2b_drafts', $fake->calls[0]['feature']);
        $this->assertStringContainsString('Nu inventa', $fake->calls[0]['system']);
        $this->assertStringContainsString('Rent Exemplu SRL', $fake->calls[0]['user']);
        $this->assertStringContainsString('rent a car', $fake->calls[0]['user']);
        // contact data and internal notes of the prospect are not sent to the AI provider
        $this->assertStringNotContainsString('office@rent.example.com', $fake->calls[0]['user']);
        $this->assertStringNotContainsString('0744111222', $fake->calls[0]['user']);
        $this->assertStringNotContainsString('confidențială', $fake->calls[0]['user']);

        $fake->reply = 'Nu respect formatul.';
        $fallback = app(ProposalGenerator::class)->generate($prospect);
        $this->assertSame('template', $fallback['via']);
        $this->assertTrue($fallback['ai_attempted']);

        Mail::assertNothingSent();
    }
}
