<?php

namespace Tests\Feature\Crm;

use App\Enums\ClaimStatus;
use App\Enums\DocumentExtractionStatus;
use App\Filament\Resources\Crm\ClaimDocumentTypes\Pages\ManageClaimDocumentTypes;
use App\Filament\Resources\Crm\Claims\ClaimResource;
use App\Filament\Resources\Crm\Claims\Pages\CreateClaim;
use App\Filament\Resources\Crm\Claims\Pages\EditClaim;
use App\Filament\Resources\Crm\Claims\Pages\ListClaims;
use App\Filament\Resources\Crm\Claims\Pages\ViewClaim;
use App\Filament\Resources\Crm\Insurers\Pages\ManageInsurers;
use App\Filament\Resources\Crm\Shared\AttachmentsPanel;
use App\Models\Attachment;
use App\Models\Claim;
use App\Models\Customer;
use App\Models\DocumentExtraction;
use App\Models\Insurer;
use App\Models\Lead;
use App\Models\Vehicle;
use App\Notifications\Crm\CrmAlertNotification;
use App\Services\Crm\AttachmentService;
use App\Services\Crm\ClaimExportService;
use App\Services\Crm\DocumentExtraction\DocumentExtractionService;
use App\Services\Crm\DocumentExtraction\ExtractionResult;
use App\Services\Crm\DocumentExtraction\ExtractorInterface;
use App\Services\Crm\DocumentExtraction\NullExtractor;
use DomainException;
use Filament\Actions\Testing\TestAction;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use ZipArchive;

class ClaimsTest extends CrmTestCase
{
    protected function attach(Claim|Lead|Vehicle $owner, string $category, ?UploadedFile $file = null): Attachment
    {
        return app(AttachmentService::class)->store($owner, $file ?? UploadedFile::fake()->image('talon.jpg', 640, 480), $category, by: $this->manager);
    }

    /** Swaps in an extractor that behaves like a configured AI provider. */
    protected function fakeConfiguredExtractor(ExtractionResult $result): object
    {
        $fake = new class($result) implements ExtractorInterface
        {
            public int $calls = 0;

            public function __construct(private ExtractionResult $result) {}

            public function name(): string
            {
                return 'fake-vision';
            }

            public function isConfigured(): bool
            {
                return true;
            }

            public function extract(Attachment $attachment): ExtractionResult
            {
                $this->calls++;

                return $this->result;
            }
        };

        $this->app->instance(ExtractorInterface::class, $fake);
        $this->app->forgetInstance(DocumentExtractionService::class);

        return $fake;
    }

    public function test_a_claim_is_created_listed_and_denied_without_permission(): void
    {
        $customer = Customer::factory()->create();
        $vehicle = Vehicle::factory()->create(['customer_id' => $customer->id]);
        $this->asManager();

        Livewire::test(CreateClaim::class)
            ->fillForm(['customer_id' => $customer->id, 'vehicle_id' => $vehicle->id, 'insurance_type' => 'CASCO',
                'insurer_name' => 'Asigurător Exemplu', 'event_date' => now()->subDays(2)->toDateString()])
            ->call('create')->assertHasNoFormErrors();

        $claim = Claim::query()->firstOrFail();
        $this->assertStringStartsWith('PG-', $claim->number);
        $this->assertSame(ClaimStatus::New, $claim->status);
        Livewire::test(ListClaims::class)->assertCanSeeTableRecords([$claim]);
        $this->assertCount(1, ClaimResource::getGlobalSearchResults($claim->number));

        $this->asLimited();
        Livewire::test(ListClaims::class)->assertForbidden();
        Livewire::test(CreateClaim::class)->assertForbidden();
        Livewire::test(ViewClaim::class, ['record' => $claim->getKey()])->assertForbidden();

        // reception: claims view + create, but no update
        $this->actingAs($this->userWithRole('reception'));
        Livewire::test(EditClaim::class, ['record' => $claim->getKey()])->assertForbidden();
        Livewire::test(ViewClaim::class, ['record' => $claim->getKey()])->assertActionHidden('changeStatus')->assertActionHidden('export');
    }

    public function test_possible_duplicates_are_warned_about_and_need_explicit_confirmation(): void
    {
        $vehicle = Vehicle::factory()->create(['vin' => 'WVWZZZ1JZXW000001', 'plate' => 'B123ABC']);
        $eventDate = now()->subDays(4)->toDateString();
        $existing = Claim::factory()->create(['vehicle_id' => $vehicle->id, 'event_date' => $eventDate]);
        $this->asManager();
        $form = ['customer_id' => $existing->customer_id, 'vehicle_id' => $vehicle->id, 'insurance_type' => 'RCA', 'event_date' => $eventDate];

        $page = Livewire::test(CreateClaim::class)->fillForm($form)->call('create')
            ->assertNotified('Posibil dosar duplicat')
            ->assertSee($existing->number)
            ->assertSee('Am verificat dosarele de mai sus');
        $this->assertSame(1, Claim::query()->count(), 'nothing is saved before the explicit confirmation');

        // saving again without ticking is still blocked
        $page->call('create');
        $this->assertSame(1, Claim::query()->count());

        $page->fillForm(['confirm_duplicate' => true])->call('create')->assertHasNoFormErrors();
        $this->assertSame(2, Claim::query()->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'claim.duplicate_override']);
    }

    public function test_the_same_insurer_claim_number_is_a_duplicate_and_distinct_claims_are_not(): void
    {
        $existing = Claim::factory()->create(['insurer_claim_number' => 'AB-2026-777']);
        $this->asManager();

        Livewire::test(CreateClaim::class)
            ->fillForm(['insurance_type' => 'CASCO', 'insurer_claim_number' => 'AB-2026-777'])->call('create')
            ->assertNotified('Posibil dosar duplicat');

        Livewire::test(CreateClaim::class)
            ->fillForm(['insurance_type' => 'CASCO', 'insurer_claim_number' => 'ZZ-1'])->call('create')
            ->assertHasNoFormErrors();
        $this->assertDatabaseHas('claims', ['insurer_claim_number' => 'ZZ-1']);

        // editing a claim never reports the claim itself
        Livewire::test(EditClaim::class, ['record' => $existing->getKey()])->fillForm(['notes' => 'actualizat'])->call('save')->assertHasNoFormErrors();
    }

    public function test_missing_required_documents_are_shown_and_cleared_by_uploads(): void
    {
        $claim = Claim::factory()->create(['insurance_type' => 'RCA']);
        $required = $claim->requiredDocumentTypes();
        $this->assertGreaterThan(1, $required->count());
        $this->asManager();

        Livewire::test(ViewClaim::class, ['record' => $claim->getKey()])
            ->assertSee('Documente obligatorii lipsă ('.$required->count().')');

        $panel = Livewire::test(AttachmentsPanel::class, ['record' => $claim, 'checklist' => true]);
        foreach ($required as $type) {
            $panel->assertSee($type->name);
        }

        $first = $required->first();
        $panel->call('selectCategory', $first->key)
            ->set('files', [UploadedFile::fake()->image('document.jpg', 300, 200)])
            ->call('save')->assertHasNoErrors();

        $this->assertSame($required->count() - 1, $claim->refresh()->missingRequiredDocuments()->count());
        $this->assertFalse($claim->missingRequiredDocuments()->contains('key', $first->key));
        $attachment = $claim->attachments()->firstOrFail();
        $this->assertSame('private', $attachment->disk);
        Storage::disk('private')->assertExists($attachment->path);

        foreach ($required->skip(1) as $type) {
            $this->attach($claim, $type->key);
        }
        Livewire::test(ViewClaim::class, ['record' => $claim->getKey()])->assertSee('Toate documentele obligatorii sunt încărcate.');
    }

    public function test_uploads_are_validated_and_forbidden_without_update_permission(): void
    {
        $claim = Claim::factory()->create();
        $this->asManager();

        Livewire::test(AttachmentsPanel::class, ['record' => $claim])
            ->set('files', [UploadedFile::fake()->create('virus.exe', 10, 'application/x-msdownload')])
            ->call('save')->assertHasErrors(['files.0']);
        $this->assertSame(0, $claim->attachments()->count());

        // reception may view claims but not change them
        $attachment = $this->attach($claim, 'other');
        $this->actingAs($this->userWithRole('reception'));
        Livewire::test(AttachmentsPanel::class, ['record' => $claim])
            ->assertSee($attachment->original_name)
            ->set('files', [UploadedFile::fake()->image('x.jpg')])->call('save')->assertForbidden();
        Livewire::test(AttachmentsPanel::class, ['record' => $claim])->call('delete', $attachment->id)->assertForbidden();

        $this->asLimited();
        Livewire::test(AttachmentsPanel::class, ['record' => $claim])->assertForbidden();
    }

    public function test_staff_can_show_and_hide_a_file_in_the_client_portal_and_it_is_audited(): void
    {
        $customer = Customer::factory()->create();
        $claim = Claim::factory()->create(['customer_id' => $customer->id]);
        $attachment = $this->attach($claim, 'other');
        $this->assertFalse($attachment->fresh()->is_customer_visible);
        $portal = app(\App\Services\Portal\PortalDocuments::class);
        $this->assertNull($portal->find($customer, $attachment->id));

        $this->asManager();
        Livewire::test(AttachmentsPanel::class, ['record' => $claim])
            ->assertSee('Intern (clientul nu îl vede)')
            ->assertSee('Arată clientului')
            ->call('toggleCustomerVisible', $attachment->id)
            ->assertSee('Vizibil în portalul clientului')
            ->assertSee('Ascunde');

        $this->assertTrue($attachment->fresh()->is_customer_visible);
        $this->assertNotNull($portal->find($customer, $attachment->id));
        $this->assertDatabaseHas('audit_logs', ['action' => 'attachment.shared_with_customer', 'subject_id' => $attachment->id, 'user_id' => $this->manager->id]);

        Livewire::test(AttachmentsPanel::class, ['record' => $claim])->call('toggleCustomerVisible', $attachment->id);
        $this->assertFalse($attachment->fresh()->is_customer_visible);
        $this->assertNull($portal->find($customer, $attachment->id));
        $this->assertDatabaseHas('audit_logs', ['action' => 'attachment.hidden_from_customer', 'subject_id' => $attachment->id]);
    }

    public function test_portal_visibility_toggle_needs_update_permission_and_the_owning_record(): void
    {
        $claim = Claim::factory()->create();
        $attachment = $this->attach($claim, 'other');
        $foreign = $this->attach(Claim::factory()->create(), 'other');

        // reception may view claims but not change them: sees the state, gets no toggle
        $this->actingAs($this->userWithRole('reception'));
        Livewire::test(AttachmentsPanel::class, ['record' => $claim])
            ->assertDontSee('Arată clientului')
            ->call('toggleCustomerVisible', $attachment->id)->assertForbidden();
        $this->assertFalse($attachment->fresh()->is_customer_visible);

        $this->asManager();
        try {
            Livewire::test(AttachmentsPanel::class, ['record' => $claim])->call('toggleCustomerVisible', $foreign->id);
        } catch (\Throwable) {
            // ModelNotFound → 404
        }
        $this->assertFalse($foreign->fresh()->is_customer_visible);

        // Vehicles have no portal listing: no toggle there.
        $vehicle = Vehicle::factory()->create();
        $onVehicle = $this->attach($vehicle, 'other');
        Livewire::test(AttachmentsPanel::class, ['record' => $vehicle])
            ->assertDontSee('Arată clientului')
            ->call('toggleCustomerVisible', $onVehicle->id)->assertForbidden();
    }

    public function test_an_attachment_of_another_record_cannot_be_deleted_through_the_panel(): void
    {
        $claim = Claim::factory()->create();
        $foreign = $this->attach(Claim::factory()->create(), 'other');
        $this->asManager();

        try {
            Livewire::test(AttachmentsPanel::class, ['record' => $claim])->call('delete', $foreign->id);
        } catch (\Throwable) {
            // ModelNotFound → 404
        }

        $this->assertDatabaseHas('attachments', ['id' => $foreign->id, 'deleted_at' => null]);
    }

    public function test_attachment_download_and_thumbnail_are_authorised_per_owner_module(): void
    {
        $claimFile = $this->attach(Claim::factory()->create(), 'damage_photos');
        $leadFile = $this->attach(Lead::factory()->create(), 'photo_damage');

        // guests are sent to the login page
        $this->get(route('crm.attachments.download', $claimFile))->assertRedirect();

        // no module permission at all
        $this->asLimited();
        $this->get(route('crm.attachments.download', $claimFile))->assertForbidden();
        $this->get(route('crm.attachments.thumbnail', $claimFile))->assertForbidden();

        // marketing has neither claims.view nor leads.view
        $this->actingAs($this->userWithRole('marketing'));
        $this->get(route('crm.attachments.download', $leadFile))->assertForbidden();

        // b2b-agent: leads.view but NOT claims.view → guessing the id of a claim file does not help (IDOR)
        $this->actingAs($this->userWithRole('b2b-agent'));
        $this->get(route('crm.attachments.download', $leadFile))->assertOk();
        $this->get(route('crm.attachments.download', $claimFile))->assertForbidden();
        $this->get(route('crm.attachments.thumbnail', $claimFile))->assertForbidden();

        $this->asManager();
        $this->get(route('crm.attachments.download', $claimFile))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $thumb = $this->get(route('crm.attachments.thumbnail', $claimFile));
        $thumb->assertOk()->assertHeader('content-type', 'image/jpeg');
        $this->assertNotFalse(@imagecreatefromstring($thumb->getContent()));
        $this->get(route('crm.attachments.download', 999999))->assertNotFound();
        $this->assertDatabaseHas('audit_logs', ['action' => 'attachment.downloaded']);
    }

    public function test_status_flow_uses_transitions_with_history(): void
    {
        $claim = Claim::factory()->create();
        $this->asManager();

        Livewire::test(ViewClaim::class, ['record' => $claim->getKey()])
            ->callAction('changeStatus', ['status' => 'submitted', 'note' => 'Depus la asigurător'])->assertHasNoActionErrors();

        $this->assertSame(ClaimStatus::Submitted, $claim->refresh()->status);
        $this->assertDatabaseHas('claim_status_changes', ['claim_id' => $claim->id, 'to_status' => 'submitted', 'user_id' => $this->manager->id, 'note' => 'Depus la asigurător']);
    }

    public function test_export_zip_contains_summary_and_documents_and_is_gated_and_audited(): void
    {
        $claim = Claim::factory()->create();
        $this->attach($claim, 'registration', UploadedFile::fake()->image('talon-auto.jpg'));
        $this->attach($claim, 'identity', UploadedFile::fake()->create('buletin.pdf', 20, 'application/pdf'));
        $this->attach(Claim::factory()->create(), 'identity', UploadedFile::fake()->image('alt-dosar.jpg'));

        $path = app(ClaimExportService::class)->build($claim);
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path));
        $names = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $names[] = $zip->getNameIndex($i);
        }
        $summary = $zip->getFromName('Rezumat-dosar-'.$claim->number.'.pdf');
        $zip->close();
        @unlink($path);

        $this->assertStringStartsWith('%PDF', (string) $summary);
        $this->assertCount(3, $names);
        $this->assertNotEmpty(array_filter($names, fn (string $n): bool => str_ends_with($n, '/talon-auto.jpg')));
        $this->assertNotEmpty(array_filter($names, fn (string $n): bool => str_ends_with($n, '/buletin.pdf')));
        $this->assertEmpty(array_filter($names, fn (string $n): bool => str_contains($n, 'alt-dosar')), 'files of other claims are never included');

        // reception: claims.view without claims.export
        $this->actingAs($this->userWithRole('reception'));
        $this->get(route('crm.claims.export', $claim))->assertForbidden();
        $this->assertDatabaseMissing('audit_logs', ['action' => 'claim.exported']);

        $response = $this->asManager()->get(route('crm.claims.export', $claim));
        $response->assertOk()->assertDownload('Dosar-'.$claim->number.'.zip');
        $this->assertDatabaseHas('audit_logs', ['action' => 'claim.exported']);
    }

    public function test_deadline_alerts_notify_once_per_day(): void
    {
        Notification::fake();
        Cache::flush();
        $soon = Claim::factory()->create(['deadline_at' => now()->addDay(), 'assigned_to' => $this->manager->id]);
        Claim::factory()->create(['deadline_at' => now()->addDays(20), 'assigned_to' => $this->manager->id]);
        $closed = Claim::factory()->create(['deadline_at' => now()->subDay(), 'assigned_to' => $this->manager->id]);
        $closed->transitionTo(ClaimStatus::Closed, $this->manager);

        $this->artisan('crm:claims-deadline-alerts')->assertSuccessful();
        $this->artisan('crm:claims-deadline-alerts')->assertSuccessful();

        $alerts = Notification::sent($this->manager, CrmAlertNotification::class, fn (CrmAlertNotification $n): bool => $n->kind === 'claim_deadline');
        $this->assertCount(1, $alerts);
        $this->assertFalse(ClaimResource::isOverdue($closed));
        $this->assertFalse(ClaimResource::isOverdue($soon));
    }

    public function test_extraction_is_not_configured_by_default_and_sends_nothing(): void
    {
        $this->assertInstanceOf(NullExtractor::class, app(ExtractorInterface::class));
        $claim = Claim::factory()->create(['vehicle_id' => null]);
        $attachment = $this->attach($claim, 'registration');
        $this->asManager();

        Livewire::test(ViewClaim::class, ['record' => $claim->getKey()])
            ->callAction('extractRegistration', ['attachment_id' => $attachment->id])
            ->assertHasNoActionErrors()->assertNotified('Extragere automată neconfigurată');

        $extraction = DocumentExtraction::query()->firstOrFail();
        $this->assertSame(DocumentExtractionStatus::Pending, $extraction->status);
        $this->assertSame('none', $extraction->provider);
        $this->assertNull($extraction->extracted);
        $this->assertNull($claim->refresh()->vehicle_id, 'nothing is applied without validation');

        // the employee types the values by hand and validates them
        Livewire::test(ViewClaim::class, ['record' => $claim->getKey()])
            ->callAction('validateExtraction', ['values' => ['plate' => 'B 77 XYZ', 'vin' => 'WVWZZZ1JZXW000009', 'make' => 'Dacia', 'year' => '2019']])
            ->assertHasNoActionErrors();

        $vehicle = $claim->refresh()->vehicle;
        $this->assertNotNull($vehicle);
        $this->assertSame('B77XYZ', $vehicle->plate);
        $this->assertSame('Dacia', $vehicle->make);
        $this->assertSame(DocumentExtractionStatus::Validated, $extraction->refresh()->status);
        $this->assertSame($this->manager->id, $extraction->validated_by);
    }

    public function test_ai_extraction_requires_explicit_confirmation_and_human_validation(): void
    {
        $fake = $this->fakeConfiguredExtractor(ExtractionResult::success(['plate' => 'CJ10ABC', 'vin' => 'WVWZZZ1JZXW000123', 'make' => 'Skoda', 'model' => 'Octavia']));
        $vehicle = Vehicle::factory()->create(['plate' => 'B01OLD', 'make' => 'Necunoscut', 'vin' => null]);
        $claim = Claim::factory()->create(['vehicle_id' => $vehicle->id]);
        $attachment = $this->attach($claim, 'registration');
        $this->asManager();

        // 1. no confirmation → nothing is sent to the provider
        Livewire::test(ViewClaim::class, ['record' => $claim->getKey()])
            ->callAction('extractRegistration', ['attachment_id' => $attachment->id, 'confirm_send' => false])
            ->assertHasActionErrors(['confirm_send']);
        $this->assertSame(0, $fake->calls);

        try {
            app(DocumentExtractionService::class)->start($attachment, false, $this->manager);
            $this->fail('The service must refuse to send without confirmation.');
        } catch (DomainException) {
            $this->assertSame(0, $fake->calls);
            $this->assertSame(0, DocumentExtraction::query()->count());
        }

        // 2. confirmed → extracted, but the vehicle is untouched
        Livewire::test(ViewClaim::class, ['record' => $claim->getKey()])
            ->callAction('extractRegistration', ['attachment_id' => $attachment->id, 'confirm_send' => true])
            ->assertHasNoActionErrors()->assertNotified('Datele au fost extrase');
        $this->assertSame(1, $fake->calls);
        $extraction = DocumentExtraction::query()->firstOrFail();
        $this->assertSame(DocumentExtractionStatus::Extracted, $extraction->status);
        $this->assertSame('Skoda', $extraction->extracted['make']);
        $this->assertSame('Necunoscut', $vehicle->refresh()->make, 'AI output is never applied automatically');
        $this->assertSame('B01OLD', $vehicle->plate);
        $this->assertDatabaseHas('audit_logs', ['action' => 'document_extraction.image_sent']);

        // 3. the human corrects one value and validates → only then the vehicle changes
        Livewire::test(ViewClaim::class, ['record' => $claim->getKey()])
            ->mountAction('validateExtraction')
            ->assertActionDataSet(fn (array $data): bool => $data['values']['make'] === 'Skoda' && $data['extracted']['plate'] === 'CJ10ABC')
            ->setActionData(['values' => ['model' => 'Octavia Combi']])
            ->callMountedAction()->assertHasNoActionErrors();

        $vehicle->refresh();
        $this->assertSame('Skoda', $vehicle->make);
        $this->assertSame('Octavia Combi', $vehicle->model);
        $this->assertSame('CJ10ABC', $vehicle->plate);
        $this->assertSame('Octavia Combi', $extraction->refresh()->validated['model']);
        $this->assertSame('Octavia', $extraction->extracted['model'], 'the raw extraction is kept for audit');
        $this->assertDatabaseHas('audit_logs', ['action' => 'document_extraction.validated']);
    }

    public function test_an_extraction_can_be_rejected_and_a_foreign_attachment_cannot_be_extracted(): void
    {
        $this->fakeConfiguredExtractor(ExtractionResult::success(['make' => 'Ford']));
        $vehicle = Vehicle::factory()->create(['make' => 'Opel']);
        $claim = Claim::factory()->create(['vehicle_id' => $vehicle->id]);
        $attachment = $this->attach($claim, 'registration');
        $foreign = $this->attach(Claim::factory()->create(), 'registration');
        $this->asManager();

        Livewire::test(ViewClaim::class, ['record' => $claim->getKey()])
            ->callAction('extractRegistration', ['attachment_id' => $foreign->id, 'confirm_send' => true])
            ->assertHasActionErrors(['attachment_id']);
        $this->assertSame(0, DocumentExtraction::query()->count());

        app(DocumentExtractionService::class)->start($attachment, true, $this->manager);
        Livewire::test(ViewClaim::class, ['record' => $claim->getKey()])->callAction('rejectExtraction');

        $this->assertSame(DocumentExtractionStatus::Rejected, DocumentExtraction::query()->firstOrFail()->status);
        $this->assertSame('Opel', $vehicle->refresh()->make);
        Livewire::test(ViewClaim::class, ['record' => $claim->getKey()])->assertActionHidden('validateExtraction');
    }

    public function test_a_failed_extraction_reports_the_error(): void
    {
        $this->fakeConfiguredExtractor(ExtractionResult::failure('Furnizorul nu a răspuns.'));
        $claim = Claim::factory()->create();
        $attachment = $this->attach($claim, 'registration');

        $extraction = app(DocumentExtractionService::class)->start($attachment, true, $this->manager);

        $this->assertSame(DocumentExtractionStatus::Failed, $extraction->status);
        $this->assertSame('Furnizorul nu a răspuns.', $extraction->error);
    }

    public function test_a_deviz_is_created_from_the_claim(): void
    {
        $claim = Claim::factory()->create();
        $this->asManager();

        Livewire::test(ViewClaim::class, ['record' => $claim->getKey()])->callAction('createQuote');

        $this->assertDatabaseHas('quotes', ['claim_id' => $claim->id, 'customer_id' => $claim->customer_id, 'status' => 'draft']);
    }

    public function test_insurers_and_document_types_are_configured_by_administrators_only(): void
    {
        $this->actingAs($this->userWithRole('admin'));

        Livewire::test(ManageInsurers::class)
            ->callAction('create', ['name' => 'Asigurător Test', 'is_active' => true])->assertHasNoActionErrors();
        $this->assertDatabaseHas('insurers', ['name' => 'Asigurător Test']);

        Livewire::test(ManageClaimDocumentTypes::class)
            ->callAction('create', ['key' => 'proces_verbal', 'name' => 'Proces-verbal poliție', 'is_active' => true])
            ->assertHasNoActionErrors();
        $this->assertDatabaseHas('claim_document_types', ['key' => 'proces_verbal']);

        // reserved category keys can not be reused
        Livewire::test(ManageClaimDocumentTypes::class)
            ->callAction('create', ['key' => 'quote_pdf', 'name' => 'X'])->assertHasActionErrors(['key']);

        $this->asManager();
        Livewire::test(ManageInsurers::class)->assertForbidden();
        Livewire::test(ManageClaimDocumentTypes::class)->assertForbidden();
        $this->assertSame(1, Insurer::query()->count());
    }

    public function test_no_crm_text_claims_insurer_partnerships_or_guaranteed_acceptance(): void
    {
        $files = array_merge(
            glob(resource_path('views/filament/crm/**/*.blade.php')) ?: [], glob(resource_path('views/filament/crm/*.blade.php')) ?: [],
            glob(resource_path('views/pdf/*.blade.php')) ?: [], glob(resource_path('views/emails/crm/*.blade.php')) ?: [],
            [base_path('lang/ro/crm.php')],
        );
        $this->assertNotEmpty($files);

        foreach ($files as $file) {
            $text = mb_strtolower((string) file_get_contents($file));
            foreach (['partener agreat', 'service agreat', 'parteneri asigur', 'acceptare garantat', 'garantăm', 'aprobare garantat'] as $phrase) {
                $this->assertStringNotContainsString($phrase, $text, basename($file).' must not contain "'.$phrase.'"');
            }
        }
    }
}
