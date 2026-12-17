<?php

namespace Tests\Feature\Growth;

use App\Enums\ConsentBasis;
use App\Enums\ContactEligibility;
use App\Enums\CustomerType;
use App\Enums\EmailCampaignStatus;
use App\Enums\EmailContactStatus;
use App\Enums\EmailSendStatus;
use App\Enums\ProspectStatus;
use App\Models\Customer;
use App\Models\EmailContact;
use App\Models\EmailSend;
use App\Models\EmailSuppression;
use App\Models\Prospect;
use App\Models\Vehicle;
use App\Services\EmailMarketing\CampaignChecklist;
use App\Services\EmailMarketing\CampaignWorkflow;
use App\Services\EmailMarketing\CampaignWorkflowException;
use App\Services\EmailMarketing\ContactImporter;
use App\Services\EmailMarketing\RecipientEligibility;
use App\Services\EmailMarketing\SegmentBuilder;
use Illuminate\Support\Facades\Mail;

class EligibilityAndWorkflowTest extends EmailMarketingTestCase
{
    public function test_every_skip_reason(): void
    {
        $eligibility = app(RecipientEligibility::class);

        $ok = $this->contact(['email' => 'ok@example.com']);
        $this->assertNull($eligibility->skipReason($ok));

        $cases = [
            RecipientEligibility::UNSUBSCRIBED => ['status' => EmailContactStatus::Unsubscribed],
            RecipientEligibility::BOUNCED => ['status' => EmailContactStatus::Bounced],
            RecipientEligibility::COMPLAINED => ['status' => EmailContactStatus::Complained],
            RecipientEligibility::PENDING => ['status' => EmailContactStatus::Pending],
            RecipientEligibility::NO_CONSENT => ['consent_basis' => ConsentBasis::None],
        ];

        foreach ($cases as $reason => $attributes) {
            $this->assertSame($reason, $eligibility->skipReason($this->contact($attributes)), $reason);
        }

        $suppressed = $this->contact(['email' => 'supp@example.com']);
        EmailSuppression::suppress('SUPP@Example.com', 'manual'); // case-insensitive
        $this->assertSame(RecipientEligibility::SUPPRESSED, $eligibility->skipReason($suppressed));

        $malformed = $this->contact();
        $malformed->forceFill(['email' => 'nu-este-adresa'])->saveQuietly();
        $this->assertSame(RecipientEligibility::MALFORMED, $eligibility->skipReason($malformed->fresh()));
    }

    public function test_b2b_contacts_need_an_eligible_generic_company_mailbox(): void
    {
        $eligibility = app(RecipientEligibility::class);
        $b2b = ['consent_basis' => ConsentBasis::B2bLegitimateInterest];

        $eligibleProspect = Prospect::factory()->create(['general_email' => 'office@a.example.com', 'contact_eligibility' => ContactEligibility::EligibleB2bGeneric, 'status' => ProspectStatus::Approved]);
        $unknownProspect = Prospect::factory()->create(['contact_eligibility' => ContactEligibility::Unknown]);
        $dncProspect = Prospect::factory()->create(['contact_eligibility' => ContactEligibility::EligibleB2bGeneric, 'status' => ProspectStatus::DoNotContact]);

        $this->assertNull($eligibility->skipReason($this->contact($b2b + ['email' => 'office@a.example.com', 'prospect_id' => $eligibleProspect->id])));
        $this->assertNull($eligibility->skipReason($this->contact($b2b + ['email' => 'contact@nolink.example.com'])));

        $this->assertSame(RecipientEligibility::B2B_NOT_ELIGIBLE, $eligibility->skipReason($this->contact($b2b + ['email' => 'office@b.example.com', 'prospect_id' => $unknownProspect->id])));
        $this->assertSame(RecipientEligibility::B2B_NOT_ELIGIBLE, $eligibility->skipReason($this->contact($b2b + ['email' => 'office@c.example.com', 'prospect_id' => $dncProspect->id])));
        $this->assertSame(RecipientEligibility::B2B_NOT_ELIGIBLE, $eligibility->skipReason($this->contact($b2b + ['email' => 'ion.popescu@d.example.com'])));
        // a prospect contact with "consent" basis but marked do-not-contact is still excluded
        $this->assertSame(RecipientEligibility::B2B_NOT_ELIGIBLE, $eligibility->skipReason($this->contact(['email' => 'office@e.example.com', 'prospect_id' => $dncProspect->id])));
    }

    public function test_prepare_records_every_skip_with_reason_dedupes_and_is_idempotent(): void
    {
        $this->contact(['email' => 'unu@example.com']);
        $this->contact(['email' => 'ana.pop@gmail.com']);
        $this->contact(['email' => 'anapop+promo@gmail.com']); // same mailbox → duplicate
        $this->contact(['email' => 'dez@example.com', 'status' => EmailContactStatus::Unsubscribed]);
        $this->contact(['email' => 'faratemei@example.com', 'consent_basis' => ConsentBasis::None]);
        EmailContact::factory()->create(['email' => 'altalista@example.com']); // not in the list

        $campaign = $this->approvedCampaign();
        $eligibility = app(RecipientEligibility::class);

        $report = $eligibility->report($campaign);
        $this->assertSame(5, $report['total']);
        $this->assertSame(2, $report['eligible']);
        $this->assertSame(1, $report['skipped'][RecipientEligibility::DUPLICATE]);
        $this->assertSame(0, EmailSend::query()->count()); // report is a dry run

        $this->assertSame(['queued' => 2, 'skipped' => 3], $eligibility->prepare($campaign));
        $this->assertSame(['queued' => 0, 'skipped' => 0], $eligibility->prepare($campaign));
        $this->assertSame(5, EmailSend::query()->count());

        $skipped = EmailSend::query()->where('status', EmailSendStatus::Skipped->value)->pluck('skip_reason', 'email')->all();
        $this->assertSame([
            'anapop+promo@gmail.com' => RecipientEligibility::DUPLICATE,
            'dez@example.com' => RecipientEligibility::UNSUBSCRIBED,
            'faratemei@example.com' => RecipientEligibility::NO_CONSENT,
        ], $skipped);

        // contact added later is picked up by a second prepare, existing rows untouched
        $this->contact(['email' => 'nou@example.com']);
        $this->assertSame(['queued' => 1, 'skipped' => 0], $eligibility->prepare($campaign));
    }

    public function test_segment_builder_filters_and_previews(): void
    {
        $company = Customer::factory()->create(['type' => CustomerType::Company, 'city' => 'Reghin']);
        Vehicle::factory()->create(['customer_id' => $company->id]);
        $person = Customer::factory()->create(['type' => CustomerType::Person, 'city' => 'Târgu Mureș']);
        $prospect = Prospect::factory()->create(['industry_category' => 'transport', 'score' => 80, 'locality' => 'Sighișoara']);

        $a = $this->contact(['email' => 'a@example.com', 'customer_id' => $company->id, 'tags' => ['flote', 'vip']]);
        $b = $this->contact(['email' => 'b@example.com', 'customer_id' => $person->id, 'consent_basis' => ConsentBasis::ExistingCustomer]);
        $c = $this->contact(['email' => 'office@c.example.com', 'prospect_id' => $prospect->id, 'consent_basis' => ConsentBasis::B2bLegitimateInterest]);
        $d = $this->contact(['email' => 'd@example.com', 'status' => EmailContactStatus::Unsubscribed, 'locality' => 'Reghin']);

        $segments = app(SegmentBuilder::class);
        $ids = fn (array $segment) => $segments->query($this->list->id, $segment)->orderBy('id')->pluck('id')->all();

        $this->assertSame([$a->id, $b->id, $c->id, $d->id], $ids([]));
        $this->assertSame([$d->id], $ids(['statuses' => ['unsubscribed']]));
        $this->assertSame([$b->id], $ids(['consent_bases' => ['existing_customer']]));
        $this->assertSame([$a->id, $b->id], $ids(['audience' => 'customers']));
        $this->assertSame([$a->id], $ids(['customer_type' => 'company']));
        $this->assertSame([$a->id], $ids(['has_vehicle' => true]));
        $this->assertSame([$a->id, $d->id], $ids(['localities' => ['reghin']]));
        $this->assertSame([$c->id], $ids(['localities' => ['Sighișoara']]));
        $this->assertSame([$c->id], $ids(['prospect_industries' => ['transport'], 'prospect_min_score' => 70]));
        $this->assertSame([], $ids(['prospect_min_score' => 90]));
        $this->assertSame([$a->id], $ids(['tags' => ['vip', 'altceva']]));
        $this->assertSame([], $ids(['statuses' => ['x; DROP TABLE'], 'tags' => ['inexistent']]));
        $this->assertSame([], $segments->query(null, [])->pluck('id')->all());

        $this->assertSame(['matched' => 4, 'mailable' => 3], $segments->preview($this->list->id, []));
    }

    public function test_approval_is_a_separate_gated_step_and_sending_needs_its_own_permission(): void
    {
        $this->contact();
        $workflow = app(CampaignWorkflow::class);
        $campaign = $this->campaign();

        $denied = function (callable $action): void {
            try {
                $action();
                $this->fail('Expected CampaignWorkflowException');
            } catch (CampaignWorkflowException) {
                $this->addToAssertionCount(1);
            }
        };

        // a draft can be neither approved nor sent
        $denied(fn () => $workflow->approve($campaign, $this->approver));
        $denied(fn () => $workflow->start($campaign, $this->sender));

        $workflow->submitForApproval($campaign, $this->author);
        $this->assertSame(EmailCampaignStatus::PendingApproval, $campaign->fresh()->status);

        // the author (no approve permission) and the sender (no approve permission) cannot approve
        $denied(fn () => $workflow->approve($campaign, $this->author));
        $denied(fn () => $workflow->approve($campaign, $this->sender));
        // pending approval cannot be sent, not even by someone with send permission
        $denied(fn () => $workflow->start($campaign, $this->sender));
        $this->assertFalse($campaign->fresh()->canBeSent());

        $workflow->approve($campaign, $this->approver);
        $campaign->refresh();
        $this->assertSame(EmailCampaignStatus::Approved, $campaign->status);
        $this->assertSame($this->approver->id, $campaign->approved_by);
        $this->assertNotNull($campaign->approved_at);

        // approved, but author / approver lack email_marketing.send
        $denied(fn () => $workflow->start($campaign, $this->author));
        $denied(fn () => $workflow->start($campaign, $this->approver));
        $denied(fn () => $workflow->schedule($campaign, $this->approver, now()->addDay()));
        $this->assertSame(0, EmailSend::query()->count());

        $result = $workflow->start($campaign, $this->sender);
        $this->assertSame(['queued' => 1, 'skipped' => 0], $result);
        $this->assertSame(EmailCampaignStatus::Sending, $campaign->fresh()->status);

        Mail::assertNothingSent(); // starting only queues recipients; batches are sent by the queue
    }

    public function test_four_eyes_setting_back_to_draft_clears_approval_and_cancel_skips_queue(): void
    {
        $this->contact();
        $workflow = app(CampaignWorkflow::class);
        $both = $this->userWithPermissions(['email_marketing.update', 'email_marketing.approve', 'email_marketing.send']);

        settings()->set('email_marketing.four_eyes', true);
        $campaign = $this->campaign(['created_by' => $both->id]);
        $workflow->submitForApproval($campaign, $both);

        try {
            $workflow->approve($campaign, $both);
            $this->fail('four eyes');
        } catch (CampaignWorkflowException $e) {
            $this->assertStringContainsString('altă persoană', $e->getMessage());
        }

        $workflow->approve($campaign, $this->approver);
        $workflow->backToDraft($campaign, $both);
        $campaign->refresh();
        $this->assertSame(EmailCampaignStatus::Draft, $campaign->status);
        $this->assertNull($campaign->approved_by);
        $this->assertFalse($campaign->isApproved());

        $workflow->submitForApproval($campaign, $both);
        $workflow->approve($campaign, $this->approver);
        $workflow->start($campaign, $both);
        $workflow->pause($campaign, $both);
        $this->assertSame(EmailCampaignStatus::Paused, $campaign->fresh()->status);
        $workflow->resume($campaign, $both);
        $workflow->cancel($campaign, $both);

        $this->assertSame(EmailCampaignStatus::Cancelled, $campaign->fresh()->status);
        $this->assertSame(0, EmailSend::query()->where('status', EmailSendStatus::Queued->value)->count());
        $this->assertSame('cancelled', EmailSend::query()->value('skip_reason'));
    }

    public function test_checklist_blocks_and_warns(): void
    {
        $checklist = app(CampaignChecklist::class);
        $campaign = $this->campaign();
        $status = fn () => collect($checklist->run($campaign->fresh()))->pluck('status', 'key')->all();

        $this->assertSame('blocker', $status()['approval']);
        $this->assertSame('blocker', $status()['recipients']); // nobody in the list yet
        $this->assertSame('ok', $status()['unsubscribe']);
        $this->assertSame('ok', $status()['identity']);
        $this->assertSame('warning', $status()['mailer']); // array transport = not real delivery

        $this->contact();
        $this->contact(['status' => EmailContactStatus::Unsubscribed]);
        $campaign->forceFill(['approved_by' => $this->approver->id, 'approved_at' => now(), 'status' => EmailCampaignStatus::Approved])->save();

        $items = collect($checklist->run($campaign->fresh()))->keyBy('key');
        $this->assertSame('ok', $items['approval']['status']);
        $this->assertSame('ok', $items['recipients']['status']);
        $this->assertStringContainsString('1 destinatari eligibili din 2', $items['recipients']['message']);
        $this->assertStringContainsString('Dezabonat: 1', $items['recipients']['message']);
        $this->assertSame([], $checklist->blockers($campaign->fresh()));

        settings()->set('company.address', null);
        $this->assertSame('warning', $status()['identity']);
        settings()->set('company.name', null);
        $this->assertSame('blocker', $status()['identity']);

        settings()->set('mail.marketing_from_address', null);
        settings()->set('mail.from_address', null);
        $this->assertSame('blocker', $status()['from']);

        config(['mail.mailers.marketing' => null]);
        $this->assertSame('blocker', $status()['mailer']);

        $this->expectException(CampaignWorkflowException::class);
        app(CampaignWorkflow::class)->start($campaign->fresh(), $this->sender);
    }

    public function test_contact_import_requires_basis_and_source_and_never_resubscribes(): void
    {
        $importer = app(ContactImporter::class);
        $csv = "Email;Nume;Companie;Localitate\nNou@Example.com;Ana Pop;Firma A;Reghin\ngresit;;;\nsuprimat@example.com;;;\nvechi@example.com;;;\n";

        EmailSuppression::suppress('suprimat@example.com', 'manual');
        $old = EmailContact::factory()->create(['email' => 'vechi@example.com', 'status' => EmailContactStatus::Unsubscribed]);

        foreach ([[ConsentBasis::None, 'formular'], [ConsentBasis::Consent, '  ']] as [$basis, $source]) {
            try {
                $importer->import($csv, $basis, $source, $this->list);
                $this->fail('Expected InvalidArgumentException');
            } catch (\InvalidArgumentException) {
                $this->assertSame(1, EmailContact::query()->count());
            }
        }

        $stats = $importer->import($csv, ConsentBasis::Consent, 'Formular newsletter 2027', $this->list, ['newsletter']);

        $this->assertSame(['created' => 1, 'attached' => 2, 'suppressed' => 1, 'invalid' => 1, 'not_generic' => 0, 'kept_status' => 1], $stats);

        $new = EmailContact::query()->where('email', 'nou@example.com')->firstOrFail();
        $this->assertSame(EmailContactStatus::Subscribed, $new->status);
        $this->assertSame(ConsentBasis::Consent, $new->consent_basis);
        $this->assertSame('Formular newsletter 2027', $new->consent_source);
        $this->assertNotNull($new->consent_at);
        $this->assertSame('Reghin', $new->locality);
        $this->assertSame(['newsletter'], $new->tags);
        $this->assertSame(EmailContactStatus::Unsubscribed, $old->fresh()->status);
        $this->assertFalse(EmailContact::query()->where('email', 'suprimat@example.com')->exists());

        // B2B legitimate interest: only generic company mailboxes
        $b2b = $importer->import("email\noffice@firma.example.com\nion.popescu@firma.example.com\n", ConsentBasis::B2bLegitimateInterest, 'Listă parteneri', $this->list);
        $this->assertSame(1, $b2b['created']);
        $this->assertSame(1, $b2b['not_generic']);

        // plain list without header
        $plain = $importer->import("simplu1@example.com\nsimplu2@example.com", ConsentBasis::ExistingCustomer, 'Clienți service', null);
        $this->assertSame(2, $plain['created']);
    }
}
