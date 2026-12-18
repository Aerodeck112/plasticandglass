<?php

namespace Tests\Feature\Forms;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Attachment;
use App\Models\Claim;
use App\Models\Customer;
use App\Models\FormSubmission;
use App\Models\Lead;
use App\Services\Forms\FormCatalog;
use Illuminate\Support\Carbon;

class OtherFormsTest extends FormsTestCase
{
    protected function claimPayload(array $overrides = []): array
    {
        return array_merge([
            'last_name' => 'Ionescu', 'first_name' => 'Maria', 'email' => 'maria@example.com', 'phone' => '0744 111 222',
            'car_make' => 'Dacia', 'car_model' => 'Logan', 'car_plate' => 'IF 22 MAR',
            'damage_area' => ['Față', 'Stânga'], 'drivable' => 'Da', 'claim_open' => 'Da', 'insurer' => 'Asigurator de test', 'claim_number' => 'D-123',
            'insurance_type' => 'CASCO', 'damage_desc' => 'Lovitură bară față.',
            'request_type' => 'Programare reparație', 'time_window' => FormCatalog::TIME_WINDOWS[0], 'urgent' => 'Nu', 'gdpr' => '1',
        ], $this->guard(FormCatalog::CLAIM), $overrides);
    }

    protected function photos(int $count): array
    {
        return array_map(fn (int $i) => $this->jpeg("poza-$i.jpg", 600 + $i, 400), range(1, $count));
    }

    public function test_claim_form_enforces_three_to_eight_photos_server_side(): void
    {
        $url = route('forms.submit', ['form' => FormCatalog::CLAIM]);

        $this->post($url, $this->claimPayload(['photos' => $this->photos(2)]))->assertSessionHasErrorsIn('form_dauna-auto', ['photos']);
        $this->assertSame(0, Lead::count());

        $this->post($url, $this->claimPayload(['photos' => $this->photos(9)]))->assertSessionHasErrorsIn('form_dauna-auto', ['photos']);
        $this->assertSame(0, Lead::count());
    }

    public function test_claim_form_creates_a_claim_lead_without_a_claim_record(): void
    {
        $this->post(route('forms.submit', ['form' => FormCatalog::CLAIM]), $this->claimPayload(['photos' => $this->photos(3)]))
            ->assertSessionHasNoErrors()->assertRedirect(route('forms.thanks'));

        $lead = Lead::firstOrFail();
        $this->assertSame('claim', $lead->type->value);
        $this->assertTrue((bool) $lead->via_insurance);
        $this->assertSame(0, Claim::count());
        $this->assertSame(3, Attachment::count());

        $payload = FormSubmission::firstOrFail()->payload;
        $this->assertSame('D-123', $payload['claim_number']);
        $this->assertSame('Asigurator de test', $payload['insurer']);
        $this->assertSame('CASCO', $payload['insurance_type']);
    }

    public function test_hidden_conditional_fields_are_ignored(): void
    {
        $this->post(route('forms.submit', ['form' => FormCatalog::CLAIM]), $this->claimPayload(['claim_open' => 'Nu', 'insurance_type' => '', 'photos' => $this->photos(3)]))
            ->assertSessionHasNoErrors()->assertRedirect(route('forms.thanks'));

        $payload = FormSubmission::firstOrFail()->payload;
        $this->assertTrue(blank($payload['insurer'] ?? null));
        $this->assertTrue(blank($payload['claim_number'] ?? null));
        $this->assertFalse((bool) Lead::firstOrFail()->via_insurance);
    }

    protected function appointmentPayload(array $overrides = []): array
    {
        return array_merge([
            'service' => 'Mecanică', 'car_make' => 'Skoda', 'car_model' => 'Octavia',
            'preferred_date' => Carbon::now()->next(Carbon::WEDNESDAY)->addWeek()->format('Y-m-d'), 'time_window' => FormCatalog::TIME_WINDOWS[0],
            'last_name' => 'Marin', 'first_name' => 'Dan', 'phone' => '0755 333 444', 'gdpr' => '1',
        ], $this->guard(FormCatalog::APPOINTMENT), $overrides);
    }

    public function test_appointment_form_rejects_weekends_and_past_dates(): void
    {
        $url = route('forms.submit', ['form' => FormCatalog::APPOINTMENT]);

        $this->post($url, $this->appointmentPayload(['preferred_date' => Carbon::now()->next(Carbon::SUNDAY)->format('Y-m-d')]))->assertSessionHasErrorsIn('form_programare', ['preferred_date']);
        $this->post($url, $this->appointmentPayload(['preferred_date' => Carbon::yesterday()->format('Y-m-d')]))->assertSessionHasErrorsIn('form_programare', ['preferred_date']);
        $this->assertSame(0, Appointment::count());
    }

    public function test_appointment_form_creates_a_requested_appointment_linked_to_the_lead(): void
    {
        $payload = $this->appointmentPayload();
        $this->post(route('forms.submit', ['form' => FormCatalog::APPOINTMENT]), $payload)->assertSessionHasNoErrors()->assertRedirect(route('forms.thanks'));

        $lead = Lead::firstOrFail();
        $appointment = Appointment::firstOrFail();
        $this->assertSame('appointment', $lead->type->value);
        $this->assertSame($lead->id, $appointment->lead_id);
        $this->assertSame(AppointmentStatus::Requested, $appointment->status);
        $this->assertSame($payload['preferred_date'], $appointment->starts_at->format('Y-m-d'));
        // Phone-only customer: no e-mail was invented.
        $this->assertNull(Customer::firstOrFail()->email);
    }

    public function test_contact_form_maps_the_reason_to_the_lead_type_and_requires_company_for_b2b(): void
    {
        $base = array_merge(['name' => 'Ana Pop', 'email' => 'ana@firma-exemplu.ro', 'message' => 'Dorim o colaborare pentru flota noastră.', 'gdpr' => '1'], $this->guard(FormCatalog::CONTACT));
        $url = route('forms.submit', ['form' => FormCatalog::CONTACT]);

        $this->post($url, $base + ['reason' => 'Flotă auto'])->assertSessionHasErrorsIn('form_contact', ['company_name']);
        $this->post($url, $base + ['reason' => 'Flotă auto', 'company_name' => 'Firma Exemplu SRL', 'cui' => 'RO 123456', 'fleet_size' => '12'])
            ->assertSessionHasNoErrors()->assertRedirect(route('forms.thanks'));

        $lead = Lead::firstOrFail();
        $this->assertSame('fleet', $lead->type->value);
        $this->assertSame('Firma Exemplu SRL', Customer::firstOrFail()->company_name);
    }

    public function test_embeddable_partials_render(): void
    {
        foreach (['forms.partials.contact', 'forms.partials.quick-quote', 'forms.partials.service-short'] as $view) {
            $html = view($view, ['service' => null])->render();
            $this->assertStringContainsString('data-pg-form=', $html, $view);
            $this->assertStringContainsString('name="gdpr"', $html, $view);
        }
    }
}
