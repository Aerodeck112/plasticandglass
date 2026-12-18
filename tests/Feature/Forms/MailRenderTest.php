<?php

namespace Tests\Feature\Forms;

use App\Mail\Forms\LeadConfirmationMail;
use App\Mail\Forms\NewLeadNotificationMail;
use App\Mail\Portal\PortalAccessLinkMail;
use App\Models\Lead;
use App\Services\Forms\FormCatalog;
use Illuminate\Support\Facades\Mail;

class MailRenderTest extends FormsTestCase
{
    public function test_emails_render_without_sensitive_data(): void
    {
        Mail::fake();
        app(\App\Support\Settings::class)->set('mail.notifications_to', 'birou@example.com');
        $this->post(route('forms.submit', ['form' => FormCatalog::QUOTE]), $this->quotePayload(['car_doc' => [$this->jpeg('talon.jpg')]]))->assertRedirect(route('forms.thanks'));
        $lead = Lead::firstOrFail();
        $reference = $lead->formSubmissions()->firstOrFail()->reference;

        Mail::assertQueued(LeadConfirmationMail::class, function (LeadConfirmationMail $mail) use ($reference) {
            $html = $mail->render();

            return str_contains($html, $reference)
                && str_contains($html, '/portal/acces/')
                && ! str_contains($html, 'WVWZZZ1JZXW000001')
                && ! str_contains($html, 'Zgârietură pe aripa');
        });

        Mail::assertQueued(NewLeadNotificationMail::class, fn (NewLeadNotificationMail $mail) => str_contains($mail->render(), $reference));
    }

    public function test_portal_access_mail_renders(): void
    {
        $html = (new PortalAccessLinkMail('https://example.test/portal/acces/abc', 48))->render();
        $this->assertStringContainsString('https://example.test/portal/acces/abc', $html);
    }
}
