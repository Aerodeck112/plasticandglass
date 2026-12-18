<?php

namespace Tests\Feature\Growth;

use App\Enums\ConsentBasis;
use App\Enums\EmailCampaignStatus;
use App\Enums\EmailContactStatus;
use App\Filament\Pages\Growth\EmailMarketingSettingsPage;
use App\Filament\Resources\Growth\EmailCampaignResource;
use App\Filament\Resources\Growth\EmailCampaigns\Pages\CreateEmailCampaign;
use App\Filament\Resources\Growth\EmailCampaigns\Pages\EditEmailCampaign;
use App\Filament\Resources\Growth\EmailCampaigns\Pages\ListEmailCampaigns;
use App\Filament\Resources\Growth\EmailCampaigns\Pages\ViewEmailCampaign;
use App\Filament\Resources\Growth\EmailContacts\EmailContactResource;
use App\Filament\Resources\Growth\EmailContacts\Pages\ManageEmailContacts;
use App\Filament\Resources\Growth\EmailLists\EmailListResource;
use App\Filament\Resources\Growth\EmailLists\Pages\ManageEmailLists;
use App\Filament\Resources\Growth\EmailSuppressions\EmailSuppressionResource;
use App\Filament\Resources\Growth\EmailSuppressions\Pages\ManageEmailSuppressions;
use App\Filament\Resources\Growth\EmailTemplates\EmailTemplateResource;
use App\Filament\Resources\Growth\EmailTemplates\Pages\CreateEmailTemplate;
use App\Filament\Resources\Growth\EmailTemplates\Pages\EditEmailTemplate;
use App\Mail\Growth\CampaignMail;
use App\Models\EmailCampaign;
use App\Models\EmailContact;
use App\Models\EmailList;
use App\Models\EmailSend;
use App\Models\EmailSuppression;
use App\Models\EmailTemplate;
use App\Services\EmailMarketing\EmailMarketingSettings;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

class EmailAdminTest extends EmailMarketingTestCase
{
    public function test_every_email_screen_is_denied_without_permission(): void
    {
        $campaign = $this->campaign();
        $this->actingAs($this->userWithRole('limited'));

        foreach ([
            EmailCampaignResource::getUrl('index'), EmailCampaignResource::getUrl('create'),
            EmailCampaignResource::getUrl('view', ['record' => $campaign]), EmailCampaignResource::getUrl('edit', ['record' => $campaign]),
            EmailListResource::getUrl('index'), EmailContactResource::getUrl('index'), EmailTemplateResource::getUrl('index'),
            EmailTemplateResource::getUrl('create'), EmailSuppressionResource::getUrl('index'), EmailMarketingSettingsPage::getUrl(),
        ] as $url) {
            $this->get($url)->assertForbidden();
        }
    }

    public function test_lists_are_managed_and_a_list_with_campaigns_cannot_be_deleted(): void
    {
        $this->campaign();
        $this->actingAs($this->userWithRole('admin'));

        Livewire::test(ManageEmailLists::class)
            ->assertCanSeeTableRecords([$this->list])
            ->callAction('create', ['name' => 'Clienți flote', 'type' => 'customers', 'description' => 'Clienți companii'])
            ->assertHasNoActionErrors()
            ->callTableAction('delete', $this->list);

        $this->assertNotNull(EmailList::query()->where('name', 'Clienți flote')->first());
        $this->assertNotNull($this->list->fresh(), 'A list used by a campaign must survive.');
    }

    public function test_manual_contact_needs_a_legal_basis_with_source_and_respects_suppression(): void
    {
        EmailSuppression::suppress('exclus@exemplu.test', 'unsubscribe');
        $this->actingAs($this->author);

        Livewire::test(ManageEmailContacts::class)
            ->callAction('create', ['email' => 'Nou@Exemplu.test', 'status' => 'subscribed', 'consent_basis' => 'none'])
            ->assertHasActionErrors(['consent_basis']);

        Livewire::test(ManageEmailContacts::class)
            ->callAction('create', ['email' => 'nou@exemplu.test', 'status' => 'subscribed', 'consent_basis' => 'consent'])
            ->assertHasActionErrors(['consent_source']);

        Livewire::test(ManageEmailContacts::class)
            ->callAction('create', ['email' => 'exclus@exemplu.test', 'status' => 'subscribed', 'consent_basis' => 'consent', 'consent_source' => 'formular'])
            ->assertHasActionErrors(['email']);

        Livewire::test(ManageEmailContacts::class)
            ->callAction('create', ['email' => 'Nou@Exemplu.test', 'name' => 'Ana', 'status' => 'subscribed', 'consent_basis' => 'consent', 'consent_source' => 'Formular newsletter', 'lists' => [$this->list->getKey()]])
            ->assertHasNoActionErrors();

        $contact = EmailContact::query()->where('email', 'nou@exemplu.test')->firstOrFail();
        $this->assertSame(ConsentBasis::Consent, $contact->consent_basis);
        $this->assertNotNull($contact->consent_at);
        $this->assertTrue($contact->lists()->whereKey($this->list->getKey())->exists());
    }

    public function test_admin_unsubscribe_is_final_and_history_is_visible(): void
    {
        $contact = $this->contact(['email' => 'client@exemplu.test']);
        $this->actingAs($this->author);

        Livewire::test(ManageEmailContacts::class)
            ->assertCanSeeTableRecords([$contact])
            ->assertTableActionExists('history')
            ->callTableAction('unsubscribe', $contact)
            ->assertTableActionHidden('unsubscribe', $contact);

        $this->assertSame(EmailContactStatus::Unsubscribed, $contact->refresh()->status);
        $this->assertTrue(EmailSuppression::isSuppressed('client@exemplu.test'));

        // Editing an unsubscribed contact cannot bring it back: the status field is not offered at all.
        Livewire::test(ManageEmailContacts::class)
            ->callTableAction('edit', $contact, ['name' => 'Nume nou', 'status' => 'subscribed']);

        $this->assertSame(EmailContactStatus::Unsubscribed, $contact->refresh()->status);
    }

    public function test_contact_csv_import_requires_basis_source_and_confirmation(): void
    {
        EmailSuppression::suppress('blocat@exemplu.test', 'bounce');
        $this->actingAs($this->author);

        $csv = "email,nume\nunu@exemplu.test,Unu\nBLOCAT@exemplu.test,Blocat\nnu-este-email,Gresit\n";

        Livewire::test(ManageEmailContacts::class)
            ->callAction('import', ['content' => $csv, 'basis' => 'consent', 'consent_source' => 'Formular', 'confirmed' => false])
            ->assertHasActionErrors(['confirmed']);

        Livewire::test(ManageEmailContacts::class)
            ->callAction('import', ['content' => $csv, 'basis' => 'consent', 'confirmed' => true])
            ->assertHasActionErrors(['consent_source']);

        $this->assertSame(0, EmailContact::query()->count());

        Livewire::test(ManageEmailContacts::class)
            ->callAction('import', ['content' => $csv, 'basis' => 'consent', 'consent_source' => 'Formular newsletter 2027', 'list_id' => $this->list->getKey(), 'confirmed' => true])
            ->assertHasNoActionErrors();

        $this->assertSame(['unu@exemplu.test'], EmailContact::query()->pluck('email')->all());
        $this->assertSame('Formular newsletter 2027', EmailContact::query()->first()->consent_source);
    }

    public function test_suppression_list_add_import_and_protected_entries(): void
    {
        $contact = $this->contact(['email' => 'cineva@exemplu.test']);
        $this->actingAs($this->userWithRole('admin'));

        Livewire::test(ManageEmailSuppressions::class)
            ->callAction('add', ['email' => 'Greseala@Exemplu.test'])
            ->assertHasNoActionErrors()
            ->callAction('import', ['type' => 'bounce', 'content' => "CINEVA@exemplu.test\nnu-e-adresa\n"])
            ->assertHasNoActionErrors();

        $this->assertTrue(EmailSuppression::isSuppressed('greseala@exemplu.test'));
        $this->assertTrue(EmailSuppression::isSuppressed('cineva@exemplu.test'));
        $this->assertSame(EmailContactStatus::Bounced, $contact->refresh()->status);

        $manual = EmailSuppression::query()->where('email', 'greseala@exemplu.test')->firstOrFail();
        $bounce = EmailSuppression::query()->where('email', 'cineva@exemplu.test')->firstOrFail();

        $this->assertTrue(EmailSuppressionResource::canDelete($manual));
        $this->assertFalse(EmailSuppressionResource::canDelete($bounce), 'Bounce / unsubscribe entries cannot be removed from the panel.');
        $this->assertFalse(EmailSuppressionResource::canEdit($manual));

        $this->actingAs($this->author);
        $this->assertFalse(EmailSuppressionResource::canDelete($manual), 'Deleting needs email_marketing.delete.');
    }

    public function test_template_editor_sanitises_html_rejects_unknown_variables_and_sends_a_test_to_self_only(): void
    {
        $this->actingAs($this->author);

        Livewire::test(CreateEmailTemplate::class)
            ->fillForm(['name' => 'Șablon', 'subject' => 'Salut {{prenume}}', 'html' => '<p>Bună {{necunoscut}}</p>'])
            ->call('create')
            ->assertHasFormErrors(['html']);

        Livewire::test(CreateEmailTemplate::class)
            ->fillForm(['name' => 'Șablon', 'subject' => 'Salut {{prenume}}', 'html' => '<p>Bună {{prenume}}</p><script>alert(1)</script><p>@php echo 1; @endphp {{ expeditor }}</p>'])
            ->call('create')
            ->assertHasNoFormErrors();

        $template = EmailTemplate::query()->where('name', 'Șablon')->firstOrFail();
        $this->assertStringNotContainsString('<script', $template->html);
        $this->assertSame('marketing', $template->type->value);

        Livewire::test(EditEmailTemplate::class, ['record' => $template->getKey()])
            ->assertActionExists('preview')
            ->callAction('sendTest')
            ->assertNotified();

        Mail::assertSent(CampaignMail::class, function (CampaignMail $mail) {
            return $mail->hasTo($this->author->email) && str_starts_with($mail->subjectLine, '[TEST] ') && ! str_contains($mail->htmlBody, '<script');
        });
        Mail::assertSent(CampaignMail::class, 1);
    }

    public function test_campaign_is_created_as_a_draft_from_a_template_with_a_normalised_segment(): void
    {
        $template = EmailTemplate::query()->create(['name' => 'T', 'type' => 'marketing', 'subject' => 'Subiect șablon', 'html' => '<p>Text șablon</p>']);
        $this->contact(['email' => 'a@exemplu.test', 'locality' => 'Reghin']);
        $this->contact(['email' => 'b@exemplu.test', 'locality' => 'Cluj-Napoca']);
        $this->actingAs($this->author);

        Livewire::test(CreateEmailCampaign::class)
            ->fillForm(['name' => 'Campanie de test', 'list_id' => $this->list->getKey()])
            ->set('data.template_id', (string) $template->getKey())
            ->assertSet('data.subject', 'Subiect șablon')
            ->assertSee('2 contacte în segment')
            ->fillForm(['segment' => ['localities' => ['Reghin'], 'audience' => null]])
            ->assertSee('1 contacte în segment')
            ->assertActionDisabled('aiDraft')
            ->call('create')
            ->assertHasNoFormErrors();

        $campaign = EmailCampaign::query()->where('name', 'Campanie de test')->firstOrFail();
        $this->assertSame(EmailCampaignStatus::Draft, $campaign->status);
        $this->assertSame($this->author->getKey(), (int) $campaign->created_by);
        $this->assertNull($campaign->approved_at);
        $this->assertSame(['localities' => ['Reghin']], $campaign->segment);
        $this->assertFalse($campaign->ai_generated);
        Mail::assertNothingSent();
    }

    public function test_workflow_buttons_follow_permissions_and_content_is_locked_after_draft(): void
    {
        $this->contact(['email' => 'a@exemplu.test']);
        $campaign = $this->campaign();

        // Author: may submit, may not approve or send.
        $this->actingAs($this->author);
        Livewire::test(ListEmailCampaigns::class)->assertCanSeeTableRecords([$campaign]);
        Livewire::test(ViewEmailCampaign::class, ['record' => $campaign->getKey()])
            ->assertActionVisible('submit')
            ->callAction('submit');

        $this->assertSame(EmailCampaignStatus::PendingApproval, $campaign->refresh()->status);
        $this->assertFalse(EmailCampaignResource::canEdit($campaign), 'Content is locked outside draft.');
        $this->get(EmailCampaignResource::getUrl('edit', ['record' => $campaign]))->assertForbidden();

        Livewire::test(ViewEmailCampaign::class, ['record' => $campaign->getKey()])
            ->assertActionHidden('approve')
            ->assertActionHidden('start');

        // Approver: approves; approval does not send anything.
        $this->actingAs($this->approver);
        Livewire::test(ViewEmailCampaign::class, ['record' => $campaign->getKey()])->callAction('approve');

        $campaign->refresh();
        $this->assertSame(EmailCampaignStatus::Approved, $campaign->status);
        $this->assertSame($this->approver->getKey(), (int) $campaign->approved_by);
        $this->assertSame(0, EmailSend::query()->count());

        // Sender: starts; recipients are materialised, delivery is left to the queue.
        $this->actingAs($this->sender);
        Livewire::test(ViewEmailCampaign::class, ['record' => $campaign->getKey()])
            ->assertActionVisible('start')
            ->callAction('start');

        $this->assertSame(EmailCampaignStatus::Sending, $campaign->refresh()->status);
        $this->assertSame(1, EmailSend::query()->where('campaign_id', $campaign->getKey())->count());

        Livewire::test(ViewEmailCampaign::class, ['record' => $campaign->getKey()])->callAction('pause');
        $this->assertSame(EmailCampaignStatus::Paused, $campaign->refresh()->status);
        $this->assertFalse(EmailCampaignResource::canDelete($campaign));
    }

    public function test_editing_a_draft_never_changes_status_or_approval(): void
    {
        $campaign = $this->campaign();
        $this->actingAs($this->author);

        Livewire::test(EditEmailCampaign::class, ['record' => $campaign->getKey()])
            ->fillForm(['subject' => 'Subiect nou', 'html' => '<p>Nou</p><script>x()</script>'])
            ->set('data.status', 'approved')
            ->call('save')
            ->assertHasNoFormErrors();

        $campaign->refresh();
        $this->assertSame('Subiect nou', $campaign->subject);
        $this->assertStringNotContainsString('<script', $campaign->html);
        $this->assertSame(EmailCampaignStatus::Draft, $campaign->status);
        $this->assertNull($campaign->approved_at);
    }

    public function test_view_page_shows_checklist_and_stats(): void
    {
        $contact = $this->contact(['email' => 'a@exemplu.test']);
        $campaign = $this->approvedCampaign();
        EmailSend::query()->create(['campaign_id' => $campaign->getKey(), 'contact_id' => $contact->getKey(), 'email' => 'x@exemplu.test', 'status' => 'skipped', 'skip_reason' => 'suppressed']);

        $this->actingAs($this->author);
        Livewire::test(ViewEmailCampaign::class, ['record' => $campaign->getKey()])
            ->assertSee('Verificări înaintea trimiterii')
            ->assertSee('Pe lista de excludere')
            ->assertSee('Contacte în campanie');
    }

    public function test_settings_page_stores_throttles_and_keeps_the_webhook_secret_write_only(): void
    {
        $this->actingAs($this->author);
        $this->assertFalse(EmailMarketingSettingsPage::canAccess());

        $this->actingAs($this->userWithRole('admin'));

        Livewire::test(EmailMarketingSettingsPage::class)
            ->fillForm(['per_minute' => 5, 'per_hour' => 50, 'four_eyes' => true, 'webhook_secret' => 'scurt'])
            ->call('save')
            ->assertHasFormErrors(['webhook_secret']);

        $page = Livewire::test(EmailMarketingSettingsPage::class)
            ->fillForm(['per_minute' => 5, 'per_hour' => 50, 'four_eyes' => true, 'webhook_secret' => 'un-secret-destul-de-lung'])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertSet('data.webhook_secret', null);

        $settings = app(EmailMarketingSettings::class);
        $this->assertSame(5, $settings->int('per_minute'));
        $this->assertTrue($settings->bool('four_eyes'));
        $this->assertSame('un-secret-destul-de-lung', $settings->webhookSecret());
        $this->assertTrue(app(\App\Support\Settings::class)->isEncrypted('email_marketing.webhook_secret'));
        $page->assertDontSee('un-secret-destul-de-lung');
    }
}
