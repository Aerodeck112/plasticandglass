<?php

namespace Tests\Feature\Crm;

use App\Filament\Resources\Crm\Leads\Pages\ViewLead;
use App\Filament\Resources\Crm\PipelineStages\Pages\ManagePipelineStages;
use App\Filament\Resources\Crm\Quotes\Pages\ViewQuote;
use App\Filament\Resources\Crm\Quotes\RelationManagers\VersionsRelationManager;
use App\Filament\Resources\Crm\Shared\CommunicationsRelationManager;
use App\Mail\Crm\AppointmentReminderMail;
use App\Mail\Crm\CustomerMessageMail;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\PipelineStage;
use App\Models\Quote;
use App\Models\QuoteItem;
use App\Services\Crm\PdfRenderer;
use App\Services\Crm\QuoteService;
use App\Services\Crm\Timeline;
use App\Support\Settings;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;

class MiscTest extends CrmTestCase
{
    public function test_mails_render_in_romanian_without_inventing_company_data(): void
    {
        $appointment = Appointment::factory()->create(['title' => 'Montaj parbriz', 'starts_at' => now()->addDay()->setTime(9, 30),
            'customer_id' => Customer::factory()->create()->id]);

        $html = (new AppointmentReminderMail($appointment))->render();
        $this->assertStringContainsString('Montaj parbriz', $html);
        $this->assertStringContainsString($appointment->starts_at->format('d.m.Y H:i'), $html);

        $message = (new CustomerMessageMail('Subiect test', "Linia unu\n<script>alert(1)</script>", 'PG-L-2026-000001'))->render();
        $this->assertStringContainsString('Linia unu', $message);
        $this->assertStringNotContainsString('<script>alert(1)</script>', $message);

        // company details appear only when they are stored in settings
        $this->assertStringNotContainsString('CUI', $html);
        app(Settings::class)->set('company.cui', 'RO-TEST-1');
        app(Settings::class)->set('company.phone', '0700 000 000');
        $this->assertStringContainsString('0700 000 000', (new AppointmentReminderMail($appointment))->render());
    }

    public function test_pdf_company_block_uses_only_filled_settings(): void
    {
        $this->assertArrayNotHasKey('cui', PdfRenderer::company());
        $this->assertArrayNotHasKey('iban', PdfRenderer::company());

        app(Settings::class)->set('company.cui', 'RO-TEST-1');
        $this->assertSame('RO-TEST-1', PdfRenderer::company()['cui']);
    }

    public function test_quote_versions_can_be_inspected(): void
    {
        $quote = Quote::factory()->create(['customer_id' => Customer::factory()->create(['email' => 'c@example.test'])->id]);
        QuoteItem::factory()->create(['quote_id' => $quote->id, 'description' => 'Poziție veche', 'quantity' => 1, 'unit_price' => 100]);
        app(QuoteService::class)->send($quote, null, $this->manager);
        $version = $quote->versions()->firstOrFail();
        $this->asManager();

        Livewire::test(VersionsRelationManager::class, ['ownerRecord' => $quote, 'pageClass' => ViewQuote::class])
            ->assertCanSeeTableRecords([$version])
            ->assertActionVisible(TestAction::make('show')->table($version))
            ->mountAction(TestAction::make('show')->table($version))
            ->assertActionMounted(TestAction::make('show')->table($version))
            ->assertMountedActionModalSee('Versiunea v1')
            ->assertMountedActionModalSee('Poziție veche');
    }

    public function test_timeline_merges_stage_changes_and_audit_entries(): void
    {
        $this->asManager();
        $lead = Lead::factory()->create();
        $lead->moveToStage(PipelineStage::query()->where('key', 'contacted')->firstOrFail(), $this->manager);
        $lead->update(['title' => 'Titlu nou']);

        $entries = Timeline::for($lead);

        $this->assertGreaterThanOrEqual(2, $entries->count());
        $this->assertTrue($entries->contains(fn ($e): bool => str_contains(json_encode($e, JSON_UNESCAPED_UNICODE), 'Contactat') || str_contains(json_encode($e, JSON_UNESCAPED_UNICODE), 'contact')));
        $this->get(\App\Filament\Resources\Crm\Leads\LeadResource::getUrl('view', ['record' => $lead]))->assertOk()->assertSee('Istoric');
    }

    public function test_a_phone_call_can_be_logged(): void
    {
        $lead = Lead::factory()->create();
        $this->asManager();

        Livewire::test(CommunicationsRelationManager::class, ['ownerRecord' => $lead, 'pageClass' => ViewLead::class])
            ->callAction(TestAction::make('log')->table(), ['channel' => 'phone', 'direction' => 'in', 'body' => 'Clientul a sunat pentru detalii.'])
            ->assertHasNoActionErrors();

        $this->assertDatabaseHas('communications', ['related_type' => 'lead', 'related_id' => $lead->id, 'channel' => 'phone', 'direction' => 'in', 'user_id' => $this->manager->id]);
    }

    public function test_pipeline_stages_are_created_and_reordered_by_administrators(): void
    {
        $this->actingAs($this->userWithRole('admin'));

        Livewire::test(ManagePipelineStages::class)
            ->callAction('create', ['key' => 'asteptare_piese', 'name' => 'Așteptare piese', 'color' => 'warning'])
            ->assertHasNoActionErrors();
        $this->assertDatabaseHas('pipeline_stages', ['key' => 'asteptare_piese', 'color' => 'warning']);

        $ids = PipelineStage::query()->ordered()->pluck('id')->all();
        $reordered = array_reverse($ids);
        Livewire::test(ManagePipelineStages::class)->call('reorderTable', array_map('strval', $reordered));
        $this->assertSame($reordered, PipelineStage::query()->ordered()->pluck('id')->all());

        // a stage can not be both "won" and "lost"
        Livewire::test(ManagePipelineStages::class)
            ->callAction('create', ['key' => 'ambele', 'name' => 'Ambele', 'color' => 'gray', 'is_won' => true, 'is_lost' => true])
            ->assertHasActionErrors();
    }
}
