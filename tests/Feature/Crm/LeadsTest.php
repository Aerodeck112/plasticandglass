<?php

namespace Tests\Feature\Crm;

use App\Events\LeadCreated;
use App\Filament\Pages\Crm\LeadKanban;
use App\Filament\Resources\Crm\Leads\LeadResource;
use App\Filament\Resources\Crm\Leads\Pages\CreateLead;
use App\Filament\Resources\Crm\Leads\Pages\ListLeads;
use App\Filament\Resources\Crm\Leads\Pages\ViewLead;
use App\Filament\Resources\Crm\PipelineStages\Pages\ManagePipelineStages;
use App\Filament\Resources\Crm\Shared\CommunicationsRelationManager;
use App\Filament\Resources\Crm\Shared\NotesRelationManager;
use App\Filament\Resources\Crm\Shared\TasksRelationManager;
use App\Mail\Crm\CustomerMessageMail;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\PipelineStage;
use App\Models\Task;
use App\Models\User;
use App\Mail\Forms\NewLeadNotificationMail;
use App\Notifications\Crm\NewLeadNotification;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

class LeadsTest extends CrmTestCase
{
    protected function stage(string $key): PipelineStage
    {
        return PipelineStage::query()->where('key', $key)->firstOrFail();
    }

    public function test_leads_are_listed_filtered_and_searchable(): void
    {
        $mine = Lead::factory()->create(['assigned_to' => $this->manager->id, 'contact_name' => 'Maria Ionescu']);
        $other = Lead::factory()->create(['contacted_at' => now()]);

        $this->asManager();

        Livewire::test(ListLeads::class)
            ->assertCanSeeTableRecords([$mine, $other])
            ->filterTable('assigned_to', $this->manager->id)
            ->assertCanSeeTableRecords([$mine])->assertCanNotSeeTableRecords([$other])
            ->resetTableFilters()
            ->filterTable('uncontacted')
            ->assertCanSeeTableRecords([$mine])->assertCanNotSeeTableRecords([$other])
            ->resetTableFilters()
            ->searchTable('Maria Ionescu')
            ->assertCanSeeTableRecords([$mine])->assertCanNotSeeTableRecords([$other]);
    }

    public function test_creating_a_lead_dispatches_the_event_and_notifies_staff(): void
    {
        Notification::fake();
        $colleague = $this->userWithRole('reception');
        $this->asManager();

        Livewire::test(CreateLead::class)
            ->fillForm(['title' => 'Parbriz fisurat', 'type' => 'quote', 'contact_name' => 'Ion Pop', 'contact_phone' => '0722000111'])
            ->call('create')
            ->assertHasNoFormErrors();

        $lead = Lead::query()->where('title', 'Parbriz fisurat')->firstOrFail();
        $this->assertSame('manual', $lead->source);
        $this->assertSame('new', $lead->stage->key);

        Notification::assertSentTo($colleague, NewLeadNotification::class);
        Notification::assertSentToTimes($colleague, NewLeadNotification::class, 1);
        Notification::assertNotSentTo($this->manager, NewLeadNotification::class); // the author is not notified
        Notification::assertNotSentTo($this->limited, NewLeadNotification::class); // no leads.view
        // Typed in by staff: in-app only, no staff e-mail.
        Mail::assertNothingQueued();
    }

    public function test_new_lead_notifications_follow_the_notification_routing_settings(): void
    {
        Notification::fake();
        $reception = $this->userWithRole('reception');
        $technician = $this->userWithRole('claims-consultant');
        $inactive = User::factory()->create(['is_active' => false]);
        $inactive->assignRole('reception');

        // Default routing for lead.created: admin, service-manager, reception.
        $lead = Lead::factory()->create(['source' => 'api']);
        event(new LeadCreated($lead));

        Notification::assertSentToTimes($reception, NewLeadNotification::class, 1);
        Notification::assertSentToTimes($this->manager, NewLeadNotification::class, 1);
        Notification::assertNotSentTo($technician, NewLeadNotification::class);
        Notification::assertNotSentTo($inactive, NewLeadNotification::class);
        $this->assertSame(['database'], (new NewLeadNotification($lead))->via($reception));

        // The administrator routes the event to service managers only (+ an extra address for e-mail).
        app(\App\Support\Settings::class)->set(\App\Services\System\NotificationRouter::settingKey('lead.created', 'roles'), ['service-manager']);
        app(\App\Support\Settings::class)->set(\App\Services\System\NotificationRouter::settingKey('lead.created', 'emails'), ['birou@example.com']);
        app(\App\Support\Settings::class)->set('mail.notifications_to', 'office@example.com');

        $second = Lead::factory()->create(['source' => 'ai_chat']);
        event(new LeadCreated($second));

        Notification::assertSentToTimes($reception, NewLeadNotification::class, 1); // nothing new
        Notification::assertSentToTimes($this->manager, NewLeadNotification::class, 2);

        // E-mail for sources that do not send their own: exactly one per address, per lead.
        foreach ([$this->manager->email, 'birou@example.com', 'office@example.com'] as $address) {
            Mail::assertQueued(NewLeadNotificationMail::class, fn (NewLeadNotificationMail $mail) => $mail->lead->is($second) && $mail->hasTo($address));
        }
        Mail::assertQueuedCount(2 + 3); // first lead: service manager + reception; second: the three addresses above
    }

    public function test_dispatchers_that_send_their_own_staff_email_suppress_the_listener_email(): void
    {
        Notification::fake();
        $reception = $this->userWithRole('reception');

        event(new LeadCreated(Lead::factory()->create(), emailStaff: false));

        Notification::assertSentToTimes($reception, NewLeadNotification::class, 1);
        Mail::assertNothingQueued();

        $lead = Lead::factory()->create(['source' => 'ai_chat']);
        event(new LeadCreated($lead));
        $mail = null;
        Mail::assertQueued(NewLeadNotificationMail::class, function (NewLeadNotificationMail $m) use (&$mail, $reception) {
            $mail = $m;

            return $m->hasTo($reception->email);
        });
        $html = $mail->render();
        $this->assertStringContainsString('asistentul AI de pe site', $html);
        $this->assertStringContainsString($lead->reference, $html);
        $this->assertStringNotContainsString('formularul', $html);
    }

    public function test_the_lead_created_event_exposes_the_lead(): void
    {
        Event::fake([LeadCreated::class]);
        $lead = Lead::factory()->create();
        LeadCreated::dispatch($lead);

        Event::assertDispatched(LeadCreated::class, fn (LeadCreated $event): bool => $event->lead->is($lead));
    }

    public function test_validation_blocks_an_incomplete_lead(): void
    {
        $this->asManager();

        Livewire::test(CreateLead::class)->fillForm(['title' => ''])->call('create')->assertHasFormErrors(['title']);
    }

    public function test_bulk_assign_requires_the_assign_permission(): void
    {
        $leads = Lead::factory()->count(2)->create();
        $colleague = $this->userWithRole('reception');

        $this->asManager();
        Livewire::test(ListLeads::class)
            ->selectTableRecords($leads->modelKeys())
            ->callAction(TestAction::make('assign')->table()->bulk(), ['assigned_to' => $colleague->id]);
        $this->assertSame(2, Lead::query()->where('assigned_to', $colleague->id)->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'leads.bulk_assigned']);

        // reception has leads.view/update but not leads.assign
        $this->actingAs($colleague);
        Livewire::test(ListLeads::class)->assertActionHidden(TestAction::make('assign')->table()->bulk());
    }

    public function test_the_filtered_list_can_be_exported_as_csv(): void
    {
        Lead::factory()->create(['contact_name' => 'Ștefan Țăran', 'title' => 'Faruri']);
        $this->asManager();

        $response = Livewire::test(ListLeads::class)->callAction(TestAction::make('exportCsv')->table());
        $response->assertFileDownloaded();
        $this->assertDatabaseHas('audit_logs', ['action' => 'leads.exported']);
    }

    public function test_csv_export_contains_utf8_rows(): void
    {
        $lead = Lead::factory()->create(['contact_name' => 'Ștefan Țăran']);

        ob_start();
        LeadResource::exportCsv([$lead->load('stage')])->sendContent();
        $csv = ob_get_clean();

        $this->assertStringContainsString('Ștefan Țăran', $csv);
        $this->assertStringContainsString($lead->reference, $csv);
        $this->assertStringContainsString('Referință', $csv);
    }

    public function test_kanban_moves_a_lead_and_records_history(): void
    {
        $lead = Lead::factory()->create();
        $this->asManager();

        Livewire::test(LeadKanban::class)
            ->assertSee($lead->reference)
            ->call('moveLead', $lead->id, $this->stage('contacted')->id);

        $this->assertSame('contacted', $lead->refresh()->stage->key);
        $this->assertDatabaseHas('lead_stage_changes', ['lead_id' => $lead->id, 'to_stage_id' => $this->stage('contacted')->id, 'user_id' => $this->manager->id]);
    }

    public function test_kanban_lost_stage_requires_a_reason(): void
    {
        $lead = Lead::factory()->create();
        $lost = $this->stage('lost');
        $this->asManager();

        $board = Livewire::test(LeadKanban::class)->call('moveLead', $lead->id, $lost->id);
        $board->assertActionMounted('markLost');
        $this->assertNotSame($lost->id, $lead->refresh()->pipeline_stage_id, 'nothing moves before the reason is given');

        $board->setActionData(['lost_reason' => ''])->callMountedAction()->assertHasActionErrors(['lost_reason']);
        $this->assertNotSame($lost->id, $lead->refresh()->pipeline_stage_id);

        $board->setActionData(['lost_reason' => 'A ales alt service'])->callMountedAction()->assertHasNoActionErrors();
        $lead->refresh();
        $this->assertSame($lost->id, $lead->pipeline_stage_id);
        $this->assertSame('A ales alt service', $lead->lost_reason);
        $this->assertNotNull($lead->closed_at);
    }

    public function test_kanban_filters_by_assignee_and_denies_moves_without_permission(): void
    {
        $mine = Lead::factory()->create(['assigned_to' => $this->manager->id]);
        $unassigned = Lead::factory()->create();
        $this->asManager();

        Livewire::test(LeadKanban::class)->set('assignee', 'me')->assertSee($mine->reference)->assertDontSee($unassigned->reference)
            ->set('assignee', 'none')->assertSee($unassigned->reference)->assertDontSee($mine->reference);

        // workshop-lead: leads.view only
        $this->actingAs($this->userWithRole('workshop-lead'));
        Livewire::test(LeadKanban::class)->assertSee($mine->reference)
            ->call('moveLead', $mine->id, $this->stage('contacted')->id)->assertForbidden();
        $this->assertSame('new', $mine->refresh()->stage->key);

        $this->asLimited();
        Livewire::test(LeadKanban::class)->assertForbidden();
    }

    public function test_lead_is_converted_to_a_new_customer(): void
    {
        $lead = Lead::factory()->create(['contact_name' => 'Ana Maria Pop', 'contact_email' => 'ana@example.test', 'contact_phone' => '0722111222']);
        $this->asManager();

        Livewire::test(ViewLead::class, ['record' => $lead->getKey()])
            ->callAction('convert', ['type' => 'person'])->assertHasNoActionErrors();

        $customer = Customer::query()->where('email', 'ana@example.test')->firstOrFail();
        $this->assertSame($customer->id, $lead->refresh()->customer_id);
        $this->assertSame('Ana', $customer->first_name);
        $this->assertDatabaseHas('audit_logs', ['action' => 'lead.converted_to_customer']);
    }

    public function test_conversion_reuses_an_existing_customer_with_the_same_contact(): void
    {
        $existing = Customer::factory()->create(['email' => 'client@example.test']);
        $lead = Lead::factory()->create(['contact_email' => 'client@example.test']);
        $this->asManager();

        Livewire::test(ViewLead::class, ['record' => $lead->getKey()])->callAction('convert', ['type' => 'person']);

        $this->assertSame($existing->id, $lead->refresh()->customer_id);
        $this->assertSame(1, Customer::query()->count());
    }

    public function test_view_page_actions_respect_permissions(): void
    {
        $lead = Lead::factory()->create();

        // workshop-lead can view leads but can do nothing else with them
        $this->actingAs($this->userWithRole('workshop-lead'));
        Livewire::test(ViewLead::class, ['record' => $lead->getKey()])
            ->assertActionHidden('moveStage')->assertActionHidden('convert')->assertActionHidden('assign')
            ->assertActionHidden('createQuote')->assertActionHidden('createClaim');

        $this->asLimited();
        Livewire::test(ViewLead::class, ['record' => $lead->getKey()])->assertForbidden();
    }

    public function test_lead_actions_create_related_records(): void
    {
        $customer = Customer::factory()->create();
        $lead = Lead::factory()->create(['customer_id' => $customer->id]);
        $this->asManager();

        Livewire::test(ViewLead::class, ['record' => $lead->getKey()])->callAction('createQuote');
        $this->assertDatabaseHas('quotes', ['lead_id' => $lead->id, 'customer_id' => $customer->id, 'status' => 'draft']);

        Livewire::test(ViewLead::class, ['record' => $lead->getKey()])->callAction('createClaim');
        $this->assertDatabaseHas('claims', ['lead_id' => $lead->id, 'customer_id' => $customer->id]);

        Livewire::test(ViewLead::class, ['record' => $lead->getKey()])->callAction('createWorkOrder');
        $this->assertDatabaseHas('work_orders', ['lead_id' => $lead->id]);

        Livewire::test(ViewLead::class, ['record' => $lead->getKey()])
            ->callAction('createAppointment', ['title' => 'Constatare', 'starts_at' => now()->addDay()->format('Y-m-d H:i:s')])
            ->assertHasNoActionErrors();
        $this->assertDatabaseHas('appointments', ['lead_id' => $lead->id, 'title' => 'Constatare']);

        Livewire::test(ViewLead::class, ['record' => $lead->getKey()])->callAction('moveStage', ['stage' => $this->stage('negotiation')->id]);
        $this->assertSame('negotiation', $lead->refresh()->stage->key);
    }

    public function test_notes_tasks_and_communications_are_managed_on_the_lead(): void
    {
        Notification::fake();
        $lead = Lead::factory()->create(['contact_email' => 'client@example.test']);
        $colleague = $this->userWithRole('reception');
        $this->asManager();
        $owner = ['ownerRecord' => $lead, 'pageClass' => ViewLead::class];

        Livewire::test(NotesRelationManager::class, $owner)
            ->callAction(TestAction::make('create')->table(), ['body' => 'Clientul revine mâine.'])->assertHasNoActionErrors();
        $this->assertDatabaseHas('notes', ['notable_type' => 'lead', 'notable_id' => $lead->id, 'user_id' => $this->manager->id]);

        Livewire::test(TasksRelationManager::class, $owner)
            ->callAction(TestAction::make('create')->table(), ['title' => 'Sună clientul', 'assigned_to' => $colleague->id, 'priority' => 'high'])
            ->assertHasNoActionErrors();
        $task = Task::query()->where('title', 'Sună clientul')->firstOrFail();
        $this->assertSame('lead', $task->taskable_type);
        Notification::assertSentTo($colleague, \App\Notifications\Crm\CrmAlertNotification::class);

        Livewire::test(TasksRelationManager::class, $owner)->callAction(TestAction::make('complete')->table($task));
        $this->assertNotNull($task->refresh()->completed_at);

        Livewire::test(CommunicationsRelationManager::class, $owner)
            ->callAction(TestAction::make('sendEmail')->table(), ['to' => 'client@example.test', 'subject' => 'Ofertă', 'body' => 'Bună ziua, revenim cu oferta.'])
            ->assertHasNoActionErrors();
        Mail::assertQueued(CustomerMessageMail::class, fn (CustomerMessageMail $mail): bool => $mail->hasTo('client@example.test'));
        $this->assertDatabaseHas('communications', ['related_type' => 'lead', 'related_id' => $lead->id, 'channel' => 'email', 'direction' => 'out']);
        $this->assertNotNull($lead->refresh()->contacted_at, 'the first communication marks the lead as contacted');
    }

    public function test_relation_managers_are_read_only_without_update_permission(): void
    {
        $lead = Lead::factory()->create();
        $this->actingAs($this->userWithRole('workshop-lead'));

        Livewire::test(NotesRelationManager::class, ['ownerRecord' => $lead, 'pageClass' => ViewLead::class])
            ->assertActionHidden(TestAction::make('create')->table());
    }

    public function test_pipeline_stage_with_leads_cannot_be_deleted_without_moving_them(): void
    {
        $stage = $this->stage('contacted');
        $lead = Lead::factory()->create(['pipeline_stage_id' => $stage->id]);
        $target = $this->stage('negotiation');
        $this->actingAs($this->userWithRole('admin'));

        Livewire::test(ManagePipelineStages::class)
            ->callAction(TestAction::make('remove')->table($stage), [])->assertHasActionErrors(['move_to']);
        $this->assertDatabaseHas('pipeline_stages', ['id' => $stage->id]);

        Livewire::test(ManagePipelineStages::class)
            ->callAction(TestAction::make('remove')->table($stage), ['move_to' => $target->id])->assertHasNoActionErrors();
        $this->assertDatabaseMissing('pipeline_stages', ['id' => $stage->id]);
        $this->assertSame($target->id, $lead->refresh()->pipeline_stage_id);

        $this->asManager();
        Livewire::test(ManagePipelineStages::class)->assertForbidden();
    }

    public function test_global_search_finds_leads(): void
    {
        $lead = Lead::factory()->create(['contact_name' => 'Gheorghe Unicul']);
        $this->asManager();

        $results = LeadResource::getGlobalSearchResults('Gheorghe Unicul');
        $this->assertCount(1, $results);
        $this->assertStringContainsString((string) $lead->id, $results->first()->url);
    }
}
