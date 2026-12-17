<?php

namespace Tests\Feature\Growth;

use App\Enums\ConsentBasis;
use App\Enums\ContactEligibility;
use App\Enums\EmailContactStatus;
use App\Enums\LeadType;
use App\Enums\ProspectStatus;
use App\Filament\Resources\Growth\Prospects\Pages\CreateProspect;
use App\Filament\Resources\Growth\Prospects\Pages\EditProspect;
use App\Filament\Resources\Growth\Prospects\Pages\ImportProspects;
use App\Filament\Resources\Growth\Prospects\Pages\ListProspects;
use App\Filament\Resources\Growth\Prospects\Pages\ViewProspect;
use App\Filament\Resources\Growth\Prospects\ProspectResource;
use App\Filament\Resources\Growth\Prospects\RelationManagers\CommunicationsRelationManager;
use App\Filament\Resources\Growth\Prospects\RelationManagers\NotesRelationManager;
use App\Models\Customer;
use App\Models\EmailContact;
use App\Models\EmailList;
use App\Models\EmailSuppression;
use App\Models\Lead;
use App\Models\Prospect;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

class ProspectAdminTest extends GrowthTestCase
{
    protected function prospect(array $attributes = []): Prospect
    {
        return Prospect::query()->create($attributes + [
            'company_name' => 'Transport Exemplu SRL',
            'website' => 'https://transport-exemplu.test',
            'general_email' => 'office@transport-exemplu.test',
            'industry_category' => 'transport',
            'locality' => 'Târgu Mureș',
            'county' => 'Mureș',
            'source_key' => 'manual',
            'source_url' => 'https://transport-exemplu.test',
            'data_verified_at' => now(),
            'contact_eligibility' => ContactEligibility::EligibleB2bGeneric,
        ]);
    }

    public function test_agent_sees_the_list_and_filters_by_score(): void
    {
        $high = $this->prospect(['score' => 80]);
        $low = $this->prospect(['company_name' => 'Alt Exemplu SRL', 'website' => 'https://alt-exemplu.test', 'general_email' => null, 'score' => 10]);

        $this->actingAs($this->userWithRole('b2b-agent'));

        Livewire::test(ListProspects::class)
            ->assertCanSeeTableRecords([$high, $low])
            ->filterTable('min_score', ['min_score' => 50])
            ->assertCanSeeTableRecords([$high])
            ->assertCanNotSeeTableRecords([$low]);
    }

    public function test_users_without_permission_are_denied(): void
    {
        $prospect = $this->prospect();
        $this->actingAs($this->userWithRole('limited'));

        $this->assertFalse(ProspectResource::canViewAny());
        $this->get(ProspectResource::getUrl('index'))->assertForbidden();
        $this->get(ProspectResource::getUrl('view', ['record' => $prospect]))->assertForbidden();
        $this->get(ProspectResource::getUrl('import'))->assertForbidden();
        $this->get(ProspectResource::getUrl('create'))->assertForbidden();
    }

    public function test_manual_create_classifies_the_address_scores_and_records_provenance(): void
    {
        $this->actingAs($this->userWithRole('b2b-agent'));

        Livewire::test(CreateProspect::class)
            ->fillForm([
                'company_name' => 'Curier Rapid Exemplu SRL',
                'website' => 'https://curier-exemplu.test',
                'industry' => 'curierat rapid',
                'locality' => 'Târgu Mureș',
                'general_email' => 'contact@curier-exemplu.test',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $prospect = Prospect::query()->where('company_name', 'Curier Rapid Exemplu SRL')->firstOrFail();

        $this->assertSame('manual', $prospect->source_key);
        $this->assertSame('https://curier-exemplu.test', $prospect->source_url);
        $this->assertNotNull($prospect->data_verified_at);
        $this->assertSame(ContactEligibility::EligibleB2bGeneric, $prospect->contact_eligibility);
        $this->assertSame(ProspectStatus::New, $prospect->status);
        $this->assertGreaterThan(0, $prospect->score);
        $this->assertNotEmpty($prospect->score_breakdown);
        $this->assertSame('source', $prospect->evidence[0]['type']);
    }

    public function test_manual_create_refuses_personal_addresses_and_duplicates(): void
    {
        $this->prospect();
        $this->actingAs($this->userWithRole('b2b-agent'));

        Livewire::test(CreateProspect::class)
            ->fillForm(['company_name' => 'Firma Noua SRL', 'general_email' => 'ion.popescu@firma-noua.test'])
            ->call('create')
            ->assertHasFormErrors(['general_email']);

        Livewire::test(CreateProspect::class)
            ->fillForm(['company_name' => 'Transport Exemplu', 'website' => 'https://www.transport-exemplu.test/contact'])
            ->call('create')
            ->assertHasFormErrors(['company_name']);

        $this->assertSame(1, Prospect::query()->count());
    }

    public function test_editing_keeps_a_blocked_prospect_blocked(): void
    {
        $prospect = $this->prospect(['contact_eligibility' => ContactEligibility::Blocked, 'status' => ProspectStatus::DoNotContact]);
        $this->actingAs($this->userWithRole('b2b-agent'));

        Livewire::test(EditProspect::class, ['record' => $prospect->getKey()])
            ->fillForm(['general_email' => 'office@transport-exemplu.test', 'proposal_draft' => 'Text modificat'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(ContactEligibility::Blocked, $prospect->refresh()->contact_eligibility);
        $this->assertSame('Text modificat', $prospect->proposal_draft);
    }

    public function test_approval_needs_the_approve_permission(): void
    {
        $prospect = $this->prospect();

        $this->actingAs($this->userWithRole('b2b-agent'));
        Livewire::test(ViewProspect::class, ['record' => $prospect->getKey()])
            ->assertSee('Transport Exemplu SRL')
            ->assertActionHidden('approve')
            ->assertActionHidden('convert')
            ->assertActionHidden('addToList');

        $this->actingAs($this->userWithRole('admin'));
        Livewire::test(ViewProspect::class, ['record' => $prospect->getKey()])
            ->assertActionVisible('approve')
            ->callAction('approve');

        $prospect->refresh();
        $this->assertSame(ProspectStatus::Approved, $prospect->status);
        $this->assertNotNull($prospect->reviewed_at);
        Mail::assertNothingSent();
        Mail::assertNothingQueued();
    }

    public function test_do_not_contact_suppresses_the_address_for_good(): void
    {
        $prospect = $this->prospect(['status' => ProspectStatus::Approved]);
        $this->actingAs($this->userWithRole('b2b-agent'));

        Livewire::test(ViewProspect::class, ['record' => $prospect->getKey()])
            ->callAction('doNotContact', ['reason' => 'Au cerut să nu fie contactați']);

        $prospect->refresh();
        $this->assertSame(ProspectStatus::DoNotContact, $prospect->status);
        $this->assertSame(ContactEligibility::Blocked, $prospect->contact_eligibility);
        $this->assertTrue(EmailSuppression::isSuppressed('OFFICE@transport-exemplu.test'));
        $this->assertSame(1, $prospect->crmNotes()->count());

        $this->actingAs($this->userWithRole('admin'));
        Livewire::test(ViewProspect::class, ['record' => $prospect->getKey()])
            ->assertActionHidden('approve')
            ->assertActionHidden('addToList');
    }

    public function test_convert_creates_a_company_customer_and_a_b2b_lead(): void
    {
        $prospect = $this->prospect(['status' => ProspectStatus::Approved, 'cui' => 'RO12345678', 'opportunity_reason' => 'Motiv de test']);
        $this->actingAs($this->userWithRole('admin'));

        Livewire::test(ViewProspect::class, ['record' => $prospect->getKey()])->callAction('convert');

        $prospect->refresh();
        $customer = Customer::query()->findOrFail($prospect->customer_id);
        $lead = Lead::query()->where('customer_id', $customer->getKey())->firstOrFail();

        $this->assertSame(ProspectStatus::Converted, $prospect->status);
        $this->assertSame('Transport Exemplu SRL', $customer->company_name);
        $this->assertSame(LeadType::B2b, $lead->type);
        $this->assertSame('b2b_prospecting', $lead->source);
        $this->assertFalse((bool) $customer->marketing_consent, 'Conversion must never imply marketing consent.');
        Mail::assertNothingSent();
        Mail::assertNothingQueued();
    }

    public function test_convert_reuses_an_existing_customer_with_the_same_cui(): void
    {
        $existing = Customer::query()->create(['type' => 'company', 'company_name' => 'Transport Exemplu', 'cui' => '12345678']);
        $prospect = $this->prospect(['status' => ProspectStatus::Approved, 'cui' => 'RO 12345678']);
        $this->actingAs($this->userWithRole('admin'));

        Livewire::test(ViewProspect::class, ['record' => $prospect->getKey()])->callAction('convert');

        $this->assertSame($existing->getKey(), $prospect->refresh()->customer_id);
        $this->assertSame(1, Customer::query()->count());
    }

    public function test_add_to_list_requires_legal_basis_source_and_confirmation(): void
    {
        $list = EmailList::query()->create(['name' => 'B2B', 'type' => 'b2b']);
        $prospect = $this->prospect(['status' => ProspectStatus::Approved]);
        $this->actingAs($this->userWithRole('admin'));

        Livewire::test(ViewProspect::class, ['record' => $prospect->getKey()])
            ->callAction('addToList', ['list_id' => $list->getKey(), 'basis' => ConsentBasis::B2bLegitimateInterest->value, 'basis_source' => 'Evaluare LIA 1', 'confirmed' => false])
            ->assertHasActionErrors(['confirmed']);

        $this->assertSame(0, EmailContact::query()->count());

        Livewire::test(ViewProspect::class, ['record' => $prospect->getKey()])
            ->callAction('addToList', ['list_id' => $list->getKey(), 'basis' => ConsentBasis::B2bLegitimateInterest->value, 'confirmed' => true])
            ->assertHasActionErrors(['basis_source']);

        Livewire::test(ViewProspect::class, ['record' => $prospect->getKey()])
            ->callAction('addToList', ['list_id' => $list->getKey(), 'basis' => ConsentBasis::B2bLegitimateInterest->value, 'basis_source' => 'Evaluare LIA 1', 'confirmed' => true])
            ->assertHasNoActionErrors();

        $contact = EmailContact::query()->where('email', 'office@transport-exemplu.test')->firstOrFail();
        $this->assertSame(EmailContactStatus::Subscribed, $contact->status);
        $this->assertSame(ConsentBasis::B2bLegitimateInterest, $contact->consent_basis);
        $this->assertSame('Evaluare LIA 1', $contact->consent_source);
        $this->assertSame($prospect->getKey(), $contact->prospect_id);
        $this->assertTrue($contact->lists()->whereKey($list->getKey())->exists());
        Mail::assertNothingSent();
        Mail::assertNothingQueued();
    }

    public function test_add_to_list_is_disabled_for_ineligible_or_unapproved_prospects(): void
    {
        EmailList::query()->create(['name' => 'B2B', 'type' => 'b2b']);
        $needsConsent = $this->prospect(['status' => ProspectStatus::Approved, 'contact_eligibility' => ContactEligibility::NeedsConsent]);
        $new = $this->prospect(['company_name' => 'Nou SRL', 'website' => 'https://nou.test', 'general_email' => 'office@nou.test']);
        $this->actingAs($this->userWithRole('admin'));

        Livewire::test(ViewProspect::class, ['record' => $needsConsent->getKey()])->assertActionDisabled('addToList');
        Livewire::test(ViewProspect::class, ['record' => $new->getKey()])->assertActionHidden('addToList');
    }

    public function test_proposal_draft_generation_and_editing_never_send(): void
    {
        $prospect = $this->prospect(['status' => ProspectStatus::Approved]);
        $this->actingAs($this->userWithRole('b2b-agent'));

        Livewire::test(ViewProspect::class, ['record' => $prospect->getKey()])->callAction('generateProposal');

        $prospect->refresh();
        $this->assertNotEmpty($prospect->proposal_subject);
        $this->assertStringContainsString('Transport Exemplu SRL', $prospect->proposal_subject.$prospect->proposal_draft);

        Livewire::test(ViewProspect::class, ['record' => $prospect->getKey()])
            ->callAction('editProposal', ['proposal_subject' => 'Subiect nou', 'proposal_draft' => 'Text nou']);

        $this->assertSame('Text nou', $prospect->refresh()->proposal_draft);
        $this->assertSame(ProspectStatus::Approved, $prospect->status);
        Mail::assertNothingSent();
        Mail::assertNothingQueued();
    }

    public function test_notes_and_communications_are_recorded_on_the_prospect(): void
    {
        $prospect = $this->prospect(['status' => ProspectStatus::Approved]);
        $this->actingAs($this->userWithRole('b2b-agent'));

        Livewire::test(NotesRelationManager::class, ['ownerRecord' => $prospect, 'pageClass' => ViewProspect::class])
            ->callTableAction('create', data: ['body' => 'Sunat, revin joi.'])
            ->assertHasNoTableActionErrors();

        Livewire::test(CommunicationsRelationManager::class, ['ownerRecord' => $prospect, 'pageClass' => ViewProspect::class])
            ->callTableAction('log', data: ['channel' => 'phone', 'direction' => 'out', 'body' => 'Discuție telefonică', 'occurred_at' => now()->subMinute()->format('Y-m-d H:i')])
            ->assertHasNoTableActionErrors();

        $this->assertSame('Sunat, revin joi.', $prospect->crmNotes()->first()->body);
        $this->assertSame(1, $prospect->communications()->count());
        $this->assertSame(ProspectStatus::Contacted, $prospect->refresh()->status);
        Mail::assertNothingSent();

        $this->actingAs($this->userWithPermissions(['prospects.view']));
        Livewire::test(NotesRelationManager::class, ['ownerRecord' => $prospect, 'pageClass' => ViewProspect::class])
            ->assertTableActionHidden('create');
    }

    public function test_csv_import_maps_previews_and_imports_only_valid_company_rows(): void
    {
        $this->prospect();
        $this->actingAs($this->userWithRole('b2b-agent'));

        $csv = implode("\n", [
            'Denumire;CUI;Oras;Website;Email',
            'Logistic Exemplu SRL;RO998877;Târgu Mureș;https://logistic-exemplu.test;office@logistic-exemplu.test',
            'Persoana SRL;;Reghin;https://persoana-exemplu.test;maria.ionescu@persoana-exemplu.test',
            ';;Reghin;;',
            'Transport Exemplu SRL;;Târgu Mureș;https://transport-exemplu.test;',
        ]);

        $page = Livewire::test(ImportProspects::class)
            ->fillForm(['content' => $csv, 'source_note' => 'https://lista-publica.test/membri'])
            ->call('analyze')
            ->assertSet('header', ['Denumire', 'CUI', 'Oras', 'Website', 'Email'])
            ->assertSet('data.mapping.company_name', 'Denumire')
            ->assertSee('Lipsește denumirea companiei.')
            ->call('import')
            ->assertSet('result.created', 2)
            ->assertSet('result.duplicates', 1)
            ->assertSet('result.invalid', 1)
            ->assertSet('result.dropped_emails', 1)
            ->assertSet('importToken', null);

        $logistic = Prospect::query()->where('company_name', 'Logistic Exemplu SRL')->firstOrFail();
        $this->assertSame('csv', $logistic->source_key);
        $this->assertSame('https://lista-publica.test/membri', $logistic->source_url);
        $this->assertSame('office@logistic-exemplu.test', $logistic->general_email);
        $this->assertNotEmpty($logistic->score_breakdown);

        $person = Prospect::query()->where('company_name', 'Persoana SRL')->firstOrFail();
        $this->assertNull($person->general_email, 'Personal addresses are never stored.');
        $this->assertSame(3, Prospect::query()->count());
    }
}
