<?php

namespace Tests\Feature\Cms;

use App\Enums\FormSubmissionStatus;
use App\Filament\Resources\Cms\FormDefinitionResource;
use App\Filament\Resources\Cms\FormDefinitionResource\Pages\CreateFormDefinition;
use App\Filament\Resources\Cms\FormDefinitionResource\Pages\EditFormDefinition;
use App\Filament\Resources\Cms\FormDefinitionResource\SchemaCodec;
use App\Filament\Resources\Cms\FormSubmissionResource;
use App\Filament\Resources\Cms\FormSubmissionResource\Pages\ListFormSubmissions;
use App\Filament\Resources\Cms\FormSubmissionResource\Pages\ViewFormSubmission;
use App\Models\Attachment;
use App\Models\AuditLog;
use App\Models\FormDefinition;
use App\Models\FormSubmission;
use App\Models\Lead;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

class FormsTest extends CmsTestCase
{
    /**
     * A schema in the Forms team vocabulary, with keys the editor has no dedicated inputs for.
     */
    protected function schema(): array
    {
        return ['steps' => [
            [
                'key' => 'contact',
                'title' => 'Date de contact',
                'hint' => 'Cum vă contactăm',
                'layout' => 'two-columns',
                'fields' => [
                    ['name' => 'name', 'type' => 'text', 'label' => 'Nume', 'required' => true, 'width' => 'half', 'autocomplete' => 'name', 'maxlength' => 120, 'map' => 'customer.name'],
                    ['name' => 'phone', 'type' => 'tel', 'label' => 'Telefon', 'required' => true, 'width' => 'half', 'inputmode' => 'tel'],
                    ['name' => 'service', 'type' => 'select', 'label' => 'Serviciu', 'required' => false, 'options_source' => 'services', 'options' => [
                        ['value' => 'parbriz', 'label' => 'Parbriz', 'service' => 'inlocuire-parbriz'],
                        ['value' => 'altul', 'label' => 'Altul'],
                    ]],
                    ['name' => 'details', 'type' => 'textarea', 'label' => 'Detalii', 'required' => false, 'show_if' => ['field' => 'service', 'in' => ['altul']], 'required_if' => ['field' => 'service', 'in' => ['altul']], 'help' => 'Descrieți pe scurt.'],
                ],
            ],
            [
                'key' => 'photos',
                'title' => 'Fotografii',
                'fields' => [
                    ['name' => 'photos', 'type' => 'file', 'label' => 'Fotografii', 'required' => false, 'accept' => ['image', 'pdf'], 'min_files' => 1, 'max_files' => 8, 'max_size_mb' => 10, 'category' => 'photo'],
                    ['name' => 'consent', 'type' => 'consent', 'label' => 'Sunt de acord cu prelucrarea datelor.', 'required' => true],
                ],
            ],
        ]];
    }

    public function test_codec_round_trip_keeps_every_key(): void
    {
        $schema = $this->schema();

        $this->assertEquals($schema, SchemaCodec::fromForm(SchemaCodec::toForm($schema)));

        $settings = ['submit_label' => 'Trimite', 'submit_note' => 'Notă', 'lead_type' => 'quote', 'closed_weekdays' => [6, 7]];
        $editor = FormDefinitionResource::toEditor(['name' => 'X', 'schema' => $schema, 'settings' => $settings]);

        $this->assertArrayNotHasKey('schema', $editor);
        $this->assertSame('Trimite', $editor['settings_submit_label']);

        $back = FormDefinitionResource::fromEditor($editor);
        $this->assertEquals($schema, $back['schema']);
        $this->assertEquals($settings, $back['settings']);
    }

    public function test_create_a_form_definition_with_steps_and_fields(): void
    {
        $this->asEditor();

        $steps = SchemaCodec::toForm(['steps' => [[
            'title' => 'Contact',
            'fields' => [
                ['name' => 'name', 'type' => 'text', 'label' => 'Nume', 'required' => true],
                ['name' => 'topic', 'type' => 'radio', 'label' => 'Subiect', 'options' => [['value' => 'a', 'label' => 'A'], ['value' => 'b', 'label' => 'B']]],
            ],
        ]]]);

        Livewire::test(CreateFormDefinition::class)
            ->fillForm([
                'name' => 'Formular test',
                'key' => 'formular-test',
                'success_message' => 'Mulțumim!',
                'is_active' => true,
                'steps' => $steps,
                'settings_submit_label' => 'Trimite cererea',
                'settings_extra' => '{"lead_type": "contact"}',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $form = FormDefinition::query()->where('key', 'formular-test')->firstOrFail();

        $this->assertSame('Contact', $form->schema['steps'][0]['title']);
        $this->assertSame(['name', 'topic'], array_column($form->schema['steps'][0]['fields'], 'name'));
        $this->assertSame([['value' => 'a', 'label' => 'A'], ['value' => 'b', 'label' => 'B']], $form->schema['steps'][0]['fields'][1]['options']);
        $this->assertTrue($form->schema['steps'][0]['fields'][0]['required']);
        $this->assertEquals(['lead_type' => 'contact', 'submit_label' => 'Trimite cererea'], $form->settings);
    }

    public function test_editing_keeps_unknown_keys_and_validates_field_names(): void
    {
        $form = FormDefinition::factory()->create([
            'key' => 'cerere-oferta-test',
            'schema' => $this->schema(),
            'settings' => ['submit_label' => 'Trimite', 'lead_type' => 'quote', 'closed_weekdays' => [6, 7]],
        ]);
        $this->asEditor();

        // Saving without touching the builder must not change the stored schema / settings.
        Livewire::test(EditFormDefinition::class, ['record' => $form->getRouteKey()])
            ->assertFormSet(['settings_submit_label' => 'Trimite'])
            ->fillForm(['name' => 'Cerere ofertă (test)'])
            ->call('save')
            ->assertHasNoFormErrors();

        $form->refresh();
        $this->assertSame('Cerere ofertă (test)', $form->name);
        $this->assertEquals($this->schema(), $form->schema);
        $this->assertEquals(['submit_label' => 'Trimite', 'lead_type' => 'quote', 'closed_weekdays' => [6, 7]], $form->settings);
        $this->assertSame('cerere-oferta-test', $form->key);

        // Duplicate field names are refused.
        $steps = SchemaCodec::toForm($this->schema());
        $steps[1]['fields'][0]['name'] = 'name';

        Livewire::test(EditFormDefinition::class, ['record' => $form->getRouteKey()])
            ->fillForm(['steps' => $steps])
            ->call('save')
            ->assertHasFormErrors(['steps']);

        // Invalid machine name and invalid JSON are refused.
        $steps = SchemaCodec::toForm($this->schema());
        $steps[0]['fields'][0]['name'] = 'Nume Client';

        Livewire::test(EditFormDefinition::class, ['record' => $form->getRouteKey()])
            ->fillForm(['steps' => $steps, 'settings_extra' => '{not json'])
            ->call('save')
            ->assertHasFormErrors(['settings_extra']);

        $this->assertEquals($this->schema(), $form->refresh()->schema);

        // A real edit: relabel a field and make it optional.
        $steps = SchemaCodec::toForm($this->schema());
        $steps[0]['fields'][1]['label'] = 'Număr de telefon';
        $steps[0]['fields'][1]['required'] = false;

        Livewire::test(EditFormDefinition::class, ['record' => $form->getRouteKey()])
            ->fillForm(['steps' => $steps])
            ->call('save')
            ->assertHasNoFormErrors();

        $phone = $form->refresh()->schema['steps'][0]['fields'][1];
        $this->assertSame('Număr de telefon', $phone['label']);
        $this->assertFalse($phone['required']);
        $this->assertSame('tel', $phone['inputmode']);
        $this->assertSame('customer.name', $form->schema['steps'][0]['fields'][0]['map']);
    }

    public function test_submissions_are_listed_viewed_and_read_only(): void
    {
        $form = FormDefinition::factory()->create(['key' => 'contact-test', 'name' => 'Contact test', 'schema' => $this->schema()]);
        $lead = Lead::factory()->create();
        $submission = FormSubmission::factory()->create([
            'form_definition_id' => $form->id,
            'form_key' => $form->key,
            'lead_id' => $lead->id,
            'status' => FormSubmissionStatus::New,
            'payload' => ['name' => 'Persoană Test', 'phone' => '0700000000', 'service' => 'parbriz', 'details' => '<script>alert(1)</script>'],
        ]);
        $attachment = Attachment::factory()->create([
            'attachable_type' => $submission->getMorphClass(),
            'attachable_id' => $submission->id,
            'disk' => 'private',
            'original_name' => 'poza-dauna.jpg',
        ]);

        $this->assertFalse(FormSubmissionResource::canCreate());

        $this->asEditor();
        $this->assertFalse(FormSubmissionResource::canCreate());
        $this->assertFalse(FormSubmissionResource::canEdit($submission));

        Livewire::test(ListFormSubmissions::class)
            ->assertCanSeeTableRecords([$submission])
            ->filterTable('status', FormSubmissionStatus::Spam->value)
            ->assertCanNotSeeTableRecords([$submission]);

        Livewire::test(ViewFormSubmission::class, ['record' => $submission->getRouteKey()])
            ->assertOk()
            ->assertSee('Persoană Test')
            ->assertSee('Nume')
            ->assertSee('poza-dauna.jpg')
            ->assertSee(route('cms.attachments.download', $attachment))
            ->assertDontSee('<script>alert(1)</script>', false)
            ->callAction('mark_processed');

        $this->assertSame(FormSubmissionStatus::Processed, $submission->refresh()->status);
        $this->assertTrue(AuditLog::query()->where('action', 'form_submission.status_changed')->exists());

        $this->get(FormSubmissionResource::getUrl('view', ['record' => $submission]))->assertOk()->assertSee('poza-dauna.jpg');

        $this->asLimited();
        Livewire::test(ListFormSubmissions::class)->assertForbidden();
        $this->get(FormSubmissionResource::getUrl('view', ['record' => $submission]))->assertForbidden();
    }

    public function test_attachments_download_only_through_the_authorised_controller(): void
    {
        $submission = FormSubmission::factory()->create();
        $lead = Lead::factory()->create();
        $linkedSubmission = FormSubmission::factory()->create(['lead_id' => $lead->id]);
        $unrelatedLead = Lead::factory()->create();

        $make = function ($owner, string $name) {
            $attachment = Attachment::factory()->create([
                'attachable_type' => $owner->getMorphClass(),
                'attachable_id' => $owner->getKey(),
                'disk' => 'private',
                'path' => 'attachments/test/'.$name,
                'original_name' => '../../'.$name,
            ]);
            Storage::disk('private')->put($attachment->path, 'continut-privat-'.$name);

            return $attachment;
        };

        $own = $make($submission, 'unu.pdf');
        $viaLead = $make($lead, 'doi.pdf');
        $unrelated = $make($unrelatedLead, 'trei.pdf');

        // The file is not reachable from the public disk.
        $this->assertFalse(Storage::disk('public')->exists($own->path));

        // Guests and users without forms.view are refused.
        $this->get(route('cms.attachments.download', $own))->assertForbidden();
        $this->asLimited()->get(route('cms.attachments.download', $own))->assertForbidden();

        $viewer = $this->userWithRole('limited');
        $viewer->givePermissionTo('forms.view');

        $response = $this->actingAs($viewer)->get(route('cms.attachments.download', $own));
        $response->assertOk();
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('attachment', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('unu.pdf', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringNotContainsString('..', (string) $response->headers->get('Content-Disposition'));
        $this->assertSame('continut-privat-unu.pdf', $response->streamedContent());
        $this->assertTrue(AuditLog::query()->where('action', 'attachment.downloaded')->exists());

        // Lead-owned files: only when the lead came from a submission AND the user may see leads.
        $this->actingAs($viewer)->get(route('cms.attachments.download', $viaLead))->assertForbidden();
        $viewer->givePermissionTo('leads.view');
        $this->actingAs($viewer->fresh())->get(route('cms.attachments.download', $viaLead))->assertOk();
        $this->actingAs($viewer->fresh())->get(route('cms.attachments.download', $unrelated))->assertForbidden();

        // Missing file → 404; deactivated user → refused.
        Storage::disk('private')->delete($own->path);
        $this->actingAs($viewer->fresh())->get(route('cms.attachments.download', $own))->assertNotFound();

        $viewer->update(['is_active' => false]);
        $this->actingAs($viewer->fresh())->get(route('cms.attachments.download', $viaLead))->assertForbidden();
    }
}
