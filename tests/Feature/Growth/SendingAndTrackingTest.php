<?php

namespace Tests\Feature\Growth;

use App\Enums\ContactEligibility;
use App\Enums\EmailCampaignStatus;
use App\Enums\EmailContactStatus;
use App\Enums\EmailSendStatus;
use App\Jobs\Growth\SendCampaignBatch;
use App\Mail\Growth\CampaignMail;
use App\Models\EmailCampaign;
use App\Models\EmailSend;
use App\Models\EmailSuppression;
use App\Models\Prospect;
use App\Services\EmailMarketing\CampaignContentBuilder;
use App\Services\EmailMarketing\CampaignSender;
use App\Services\EmailMarketing\CampaignStats;
use App\Services\EmailMarketing\CampaignWorkflow;
use App\Services\EmailMarketing\EmailMarketingSettings;
use App\Services\EmailMarketing\ImapBounceChecker;
use App\Services\EmailMarketing\LinkTracker;
use App\Services\EmailMarketing\SubscriptionManager;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use LogicException;

class SendingAndTrackingTest extends EmailMarketingTestCase
{
    protected function sending(int $contacts = 3): EmailCampaign
    {
        for ($i = 1; $i <= $contacts; $i++) {
            $this->contact(['email' => "c{$i}@example.com", 'name' => "Ana{$i} Pop"]);
        }

        $campaign = $this->approvedCampaign();
        app(CampaignWorkflow::class)->start($campaign, $this->sender);

        return $campaign->fresh();
    }

    public function test_batch_is_sent_through_the_marketing_mailer_with_unsubscribe_headers_and_no_double_send_on_rerun(): void
    {
        $campaign = $this->sending(3);
        $sender = app(CampaignSender::class);

        $result = $sender->sendBatch($campaign);

        $this->assertSame(3, $result['sent']);
        $this->assertSame(0, $result['remaining']);
        Mail::assertSentCount(3);
        Mail::assertSent(CampaignMail::class, function (CampaignMail $mail) {
            return $mail->mailer === 'marketing'
                && $mail->hasTo('c1@example.com')
                && $mail->subjectLine === 'Salut Ana1'
                && str_contains($mail->htmlBody, 'Bună, Ana1!')
                && str_contains($mail->htmlBody, '/dezabonare/')
                && str_contains($mail->htmlBody, 'Str. Test nr. 1')
                && str_contains($mail->textBody, '/dezabonare/')
                && str_contains($mail->extraHeaders['List-Unsubscribe'], '/one-click')
                && $mail->extraHeaders['List-Unsubscribe-Post'] === 'List-Unsubscribe=One-Click'
                && $mail->fromAddress === 'marketing@plasticandglass.example';
        });

        $this->assertSame(EmailCampaignStatus::Sent, $campaign->fresh()->status);
        $this->assertNotNull($campaign->fresh()->finished_at);
        $this->assertSame(3, $campaign->fresh()->stats['sent']);

        // Re-running (retry, overlapping cron, manual re-dispatch) never delivers again.
        $sender->sendBatch($campaign->fresh());
        SendCampaignBatch::dispatchSync($campaign->id);
        foreach (EmailSend::query()->pluck('id') as $id) {
            $this->assertNull($sender->sendOne($id));
        }
        $this->assertSame(['queued' => 0, 'skipped' => 0], app(\App\Services\EmailMarketing\RecipientEligibility::class)->prepare($campaign->fresh()));

        Mail::assertSentCount(3);
        $this->assertSame(3, EmailSend::query()->count());
    }

    public function test_unique_constraint_prevents_two_rows_for_the_same_campaign_and_contact(): void
    {
        $campaign = $this->sending(1);
        $send = EmailSend::query()->sole();

        $this->expectException(\Illuminate\Database\QueryException::class);
        EmailSend::query()->create(['campaign_id' => $campaign->id, 'contact_id' => $send->contact_id, 'email' => $send->email]);
    }

    public function test_throttles_limit_each_batch_and_the_campaign_resumes_later(): void
    {
        settings()->set('email_marketing.batch_size', 50);
        settings()->set('email_marketing.per_minute', 2);
        settings()->set('email_marketing.per_hour', 3);
        app()->forgetInstance(EmailMarketingSettings::class);

        $campaign = $this->sending(5);
        $sender = app(CampaignSender::class);

        $first = $sender->sendBatch($campaign);
        $this->assertSame(2, $first['sent']);
        $this->assertSame(3, $first['remaining']);
        $this->assertTrue($first['throttled']);
        $this->assertSame(0, $sender->sendBatch($campaign)['sent']); // same minute → nothing
        $this->assertSame(EmailCampaignStatus::Sending, $campaign->fresh()->status);

        $this->travel(2)->minutes();
        $this->assertSame(1, $sender->sendBatch($campaign)['sent']); // hourly cap (3) reached
        $this->travel(2)->minutes();
        $this->assertSame(0, $sender->sendBatch($campaign)['sent']);

        $this->travel(61)->minutes();
        $this->assertSame(2, $sender->sendBatch($campaign)['sent']);
        $this->assertSame(EmailCampaignStatus::Sent, $campaign->fresh()->status);
        Mail::assertSentCount(5);
    }

    public function test_unsubscribe_or_suppression_arriving_mid_campaign_is_honoured_at_send_time(): void
    {
        $campaign = $this->sending(3);
        $sends = EmailSend::query()->orderBy('id')->get();

        $sends[0]->contact->forceFill(['status' => EmailContactStatus::Unsubscribed])->save();
        EmailSuppression::suppress('C2@EXAMPLE.COM', 'manual');

        $result = app(CampaignSender::class)->sendBatch($campaign);

        $this->assertSame(1, $result['sent']);
        $this->assertSame(2, $result['skipped']);
        Mail::assertSentCount(1);
        Mail::assertSent(CampaignMail::class, fn ($mail) => $mail->hasTo('c3@example.com'));
        $this->assertSame('unsubscribed', $sends[0]->fresh()->skip_reason);
        $this->assertSame('suppressed', $sends[1]->fresh()->skip_reason);
    }

    public function test_nothing_is_sent_when_the_campaign_is_paused_unapproved_or_not_sending(): void
    {
        $campaign = $this->sending(2);
        $sender = app(CampaignSender::class);

        app(CampaignWorkflow::class)->pause($campaign, $this->sender);
        $this->assertSame(0, $sender->sendBatch($campaign->fresh())['sent']);
        SendCampaignBatch::dispatchSync($campaign->id);

        // approval removed behind the workflow's back → still refused
        $campaign->forceFill(['status' => EmailCampaignStatus::Sending, 'approved_by' => null, 'approved_at' => null])->save();
        $this->assertSame(0, $sender->sendBatch($campaign->fresh())['sent']);
        $this->assertNull($sender->sendOne(EmailSend::query()->value('id')));

        Mail::assertNothingSent();
        $this->assertSame(2, EmailSend::query()->where('status', EmailSendStatus::Queued->value)->count());
    }

    public function test_campaign_mail_cannot_go_through_the_transactional_mailer(): void
    {
        Mail::swap(new \Illuminate\Mail\MailManager($this->app)); // real mail manager, array transports
        $mail = fn () => new CampaignMail('Subiect', '<p>x</p>', 'x', 'marketing@plasticandglass.example', 'P&G');

        foreach (['transactional', null] as $mailer) {
            try {
                Mail::mailer($mailer)->to('dest@example.com')->send($mail());
                $this->fail('A campaign must not be sendable through '.($mailer ?? 'the default mailer'));
            } catch (LogicException $e) {
                $this->assertStringContainsString('marketing', $e->getMessage());
            }
        }

        $this->assertCount(0, Mail::mailer('transactional')->getSymfonyTransport()->messages());

        Mail::mailer('marketing')->to('dest@example.com')->send($mail());
        $messages = Mail::mailer('marketing')->getSymfonyTransport()->messages();
        $this->assertCount(1, $messages);
    }

    public function test_real_array_transport_message_carries_rfc8058_headers_and_both_parts(): void
    {
        Mail::swap(new \Illuminate\Mail\MailManager($this->app));
        $campaign = $this->sending(1);

        $this->assertSame(1, app(CampaignSender::class)->sendBatch($campaign)['sent']);

        $message = Mail::mailer('marketing')->getSymfonyTransport()->messages()->first()->getOriginalMessage();
        $send = EmailSend::query()->sole();

        $this->assertSame('List-Unsubscribe=One-Click', $message->getHeaders()->get('List-Unsubscribe-Post')->getBodyAsString());
        $this->assertStringContainsString('/dezabonare/'.$send->contact->unsubscribe_token.'/one-click', $message->getHeaders()->get('List-Unsubscribe')->getBodyAsString());
        $this->assertSame('marketing@plasticandglass.example', $message->getFrom()[0]->getAddress());
        $this->assertStringContainsString('Bună, Ana1!', $message->getHtmlBody());
        $this->assertStringContainsString('/e/c/'.$send->tracking_token, $message->getHtmlBody());
        $this->assertStringContainsString('/e/o/'.$send->tracking_token.'.gif', $message->getHtmlBody());
        $this->assertStringContainsString('Dezabonare:', $message->getTextBody());
        $this->assertSame(EmailSendStatus::Sent, $send->status);
        $this->assertCount(0, Mail::mailer('transactional')->getSymfonyTransport()->messages());
    }

    public function test_smtp_failure_marks_failed_hard_rejection_becomes_bounce_and_no_automatic_retry(): void
    {
        $campaign = $this->sending(2);

        Mail::shouldReceive('mailer')->with('marketing')->andReturnSelf();
        Mail::shouldReceive('to')->andReturnSelf();
        Mail::shouldReceive('send')->twice()->andThrow(new \RuntimeException('Expected response code "250" but got code "550", with message "550 5.1.1 User unknown"'));

        $sender = app(CampaignSender::class);
        $result = $sender->sendBatch($campaign);

        $this->assertSame(2, $result['failed']);
        $this->assertSame(2, EmailSend::query()->where('status', EmailSendStatus::Bounced->value)->count());
        $this->assertTrue(EmailSuppression::isSuppressed('c1@example.com'));
        $this->assertSame(EmailContactStatus::Bounced, EmailSend::query()->first()->contact->status);
        $this->assertSame(0, $sender->sendBatch($campaign->fresh())['sent']); // not retried
    }

    public function test_unsubscribe_link_needs_confirmation_and_then_suppresses(): void
    {
        $campaign = $this->sending(1);
        $send = EmailSend::query()->sole();
        $contact = $send->contact;
        $prospect = Prospect::factory()->create(['general_email' => $contact->email, 'contact_eligibility' => ContactEligibility::EligibleB2bGeneric]);
        app(CampaignSender::class)->sendBatch($campaign);

        $url = app(CampaignContentBuilder::class)->unsubscribeUrl($contact, $send);

        // GET never unsubscribes (mail scanners prefetch links)
        $this->get($url)->assertOk()->assertSee('Dezabonare')->assertSee('c1•')->assertDontSee('c1@example.com');
        $this->assertSame(EmailContactStatus::Subscribed, $contact->fresh()->status);

        $this->post($url)->assertOk()->assertSee('Ați fost dezabonat');

        $contact->refresh();
        $this->assertSame(EmailContactStatus::Unsubscribed, $contact->status);
        $this->assertNotNull($contact->unsubscribed_at);
        $this->assertTrue(EmailSuppression::isSuppressed(strtoupper($contact->email)));
        $this->assertSame('unsubscribe', EmailSuppression::query()->value('reason'));
        $this->assertSame(EmailSendStatus::Unsubscribed, $send->fresh()->status);
        $this->assertSame(ContactEligibility::Blocked, $prospect->fresh()->contact_eligibility);
        $this->assertFalse($contact->isMailable());

        // idempotent + unknown / malformed tokens
        $this->post($url)->assertOk();
        $this->get('/dezabonare/'.str_repeat('a', 64))->assertNotFound();
        $this->get('/dezabonare/abc')->assertNotFound();
        $this->post('/dezabonare/'.str_repeat('a', 64).'/one-click')->assertNotFound();
    }

    public function test_one_click_unsubscribe_works_without_session_or_csrf_token(): void
    {
        $contact = $this->contact(['email' => 'unclic@example.com']);

        // Real CSRF protection stays on for the test: the confirm form would be rejected without a token…
        $this->withMiddleware();
        $this->app['env'] = 'production';
        $this->post('/dezabonare/'.$contact->unsubscribe_token)->assertStatus(419);
        $this->assertSame(EmailContactStatus::Subscribed, $contact->fresh()->status);

        // …while the RFC 8058 endpoint accepts the provider's bare POST.
        $this->post('/dezabonare/'.$contact->unsubscribe_token.'/one-click', ['List-Unsubscribe' => 'One-Click'])
            ->assertOk()->assertSee('OK');
        $this->app['env'] = 'testing';

        $this->assertSame(EmailContactStatus::Unsubscribed, $contact->fresh()->status);
        $this->assertTrue(EmailSuppression::isSuppressed('unclic@example.com'));
        $this->get('/dezabonare/'.$contact->unsubscribe_token.'/one-click')->assertStatus(405);
    }

    public function test_open_pixel_and_click_tracking(): void
    {
        $campaign = $this->sending(1);
        app(CampaignSender::class)->sendBatch($campaign);
        $send = EmailSend::query()->sole();
        $target = 'https://www.plasticandglass.example/oferta?a=1&b=2';

        $this->get('/e/o/'.$send->tracking_token.'.gif')->assertOk()->assertHeader('Content-Type', 'image/gif');
        $this->assertSame(EmailSendStatus::Opened, $send->fresh()->status);
        $this->assertNotNull($send->fresh()->opened_at);
        $this->get('/e/o/'.str_repeat('b', 64).'.gif')->assertOk(); // unknown token: still a pixel, nothing recorded

        $this->get(app(LinkTracker::class)->trackedUrl($send->tracking_token, $target))->assertRedirect($target);
        $this->assertSame(EmailSendStatus::Clicked, $send->fresh()->status);
        $this->assertNotNull($send->fresh()->clicked_at);

        $summary = app(CampaignStats::class)->summary($campaign->fresh());
        $this->assertSame(1, $summary['sent']);
        $this->assertSame(1, $summary['opened']);
        $this->assertSame(1, $summary['clicked']);
        $this->assertSame(100.0, $summary['open_rate']);
        $this->assertSame(['sent' => 1, 'opened' => 1, 'clicked' => 1], app(CampaignStats::class)->timeline($campaign)[now()->format('Y-m-d')]);
    }

    public function test_click_redirect_is_not_an_open_redirect(): void
    {
        $campaign = $this->sending(2);
        app(CampaignSender::class)->sendBatch($campaign);
        [$send, $other] = EmailSend::query()->orderBy('id')->get()->all();
        $links = app(LinkTracker::class);
        $good = 'https://www.plasticandglass.example/oferta?a=1&b=2';
        $evil = 'https://evil.example.net/phish';
        $query = fn (array $q) => '/e/c/'.$send->tracking_token.'?'.http_build_query($q);

        // 1. arbitrary URL without / with a forged signature
        $this->get($query(['u' => LinkTracker::encode($evil)]))->assertNotFound();
        $this->get($query(['u' => LinkTracker::encode($evil), 's' => str_repeat('0', 40)]))->assertNotFound();
        // 2. valid signature of the good URL reused for another URL
        $this->get($query(['u' => LinkTracker::encode($evil), 's' => $links->signature($send->tracking_token, $good)]))->assertNotFound();
        // 3. a correctly SIGNED url that is not part of the campaign (e.g. leaked APP_KEY-independent check) is refused too
        $this->get($query(['u' => LinkTracker::encode($evil), 's' => $links->signature($send->tracking_token, $evil)]))->assertNotFound();
        // 4. signature bound to the token: another recipient's signature does not work
        $this->get($query(['u' => LinkTracker::encode($good), 's' => $links->signature($other->tracking_token, $good)]))->assertNotFound();
        // 5. non-http schemes, junk and unknown tokens
        foreach (['javascript:alert(1)', '//evil.example.net', "https://www.plasticandglass.example/oferta\r\nX: y", 'data:text/html,x'] as $bad) {
            $this->get($query(['u' => LinkTracker::encode($bad), 's' => $links->signature($send->tracking_token, $bad)]))->assertNotFound();
        }
        $this->get($query(['u' => '%%%', 's' => 'x']))->assertNotFound();
        $this->get('/e/c/'.str_repeat('c', 64).'?'.http_build_query(['u' => LinkTracker::encode($good), 's' => $links->signature(str_repeat('c', 64), $good)]))->assertNotFound();

        $this->assertNull($send->fresh()->clicked_at);
        $this->get($query(['u' => LinkTracker::encode($good), 's' => $links->signature($send->tracking_token, $good)]))->assertRedirect($good);
    }

    public function test_webhook_requires_a_valid_shared_secret_signature(): void
    {
        $contact = $this->contact(['email' => 'hook@example.com']);
        $body = json_encode(['events' => [
            ['type' => 'bounce', 'email' => 'hook@example.com', 'hard' => true, 'reason' => 'mailbox full'],
            ['type' => 'complaint', 'email' => 'spam@example.com'],
        ]]);
        $post = fn (?string $signature) => $this->call('POST', '/webhooks/email-events', [], [], [], array_filter([
            'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_SIGNATURE' => $signature,
        ]), $body);

        $post('sha256='.hash_hmac('sha256', $body, 'orice'))->assertNotFound(); // no secret configured → endpoint off

        settings()->setEncrypted('email_marketing.webhook_secret', 'un-secret-partajat-lung');
        $this->assertTrue(settings()->isEncrypted('email_marketing.webhook_secret'));

        $post(null)->assertUnauthorized();
        $post('sha256='.hash_hmac('sha256', $body, 'alt-secret-gresit-123'))->assertUnauthorized();
        $post('sha256='.hash_hmac('sha256', $body.' ', 'un-secret-partajat-lung'))->assertUnauthorized();
        $this->assertSame(EmailContactStatus::Subscribed, $contact->fresh()->status);

        $post('sha256='.hash_hmac('sha256', $body, 'un-secret-partajat-lung'))->assertOk()->assertJson(['processed' => 2]);

        $this->assertSame(EmailContactStatus::Bounced, $contact->fresh()->status);
        $this->assertTrue(EmailSuppression::isSuppressed('hook@example.com'));
        $this->assertSame('complaint', EmailSuppression::query()->where('email', 'spam@example.com')->value('reason'));
    }

    public function test_bounces_complaints_and_imports(): void
    {
        $subscriptions = app(SubscriptionManager::class);
        $soft = $this->contact(['email' => 'soft@example.com']);

        $this->assertFalse($subscriptions->recordBounce('soft@example.com', hard: false));
        $this->assertFalse($subscriptions->recordBounce('soft@example.com', hard: false));
        $this->assertSame(EmailContactStatus::Subscribed, $soft->fresh()->status);
        $this->assertTrue($subscriptions->recordBounce('soft@example.com', hard: false)); // third soft bounce
        $this->assertSame(EmailContactStatus::Bounced, $soft->fresh()->status);
        $this->assertSame(3, $soft->fresh()->bounce_count);

        $complainer = $this->contact(['email' => 'reclamant@example.com']);
        $subscriptions->recordComplaint('Reclamant@Example.com');
        $this->assertSame(EmailContactStatus::Complained, $complainer->fresh()->status);

        $result = $subscriptions->import("email\nA@example.com\nb@example.com\nnu-e-adresa\n", 'suppression');
        $this->assertSame(['processed' => 2, 'invalid' => 1], $result);
        $this->assertTrue(EmailSuppression::isSuppressed('a@example.com'));

        $hard = $this->contact(['email' => 'hard@example.com']);
        $subscriptions->import("hard@example.com", 'bounce');
        $this->assertSame(EmailContactStatus::Bounced, $hard->fresh()->status);

        $this->assertSame(['email' => 'user@example.com', 'hard' => true, 'status' => '5.1.1'],
            ImapBounceChecker::parseDsn("Reporting-MTA: dns; mx.example.com\n\nFinal-Recipient: rfc822; User@Example.com\nAction: failed\nStatus: 5.1.1\n"));
        $this->assertNull(ImapBounceChecker::parseDsn("Final-Recipient: rfc822; u@example.com\nAction: delayed\nStatus: 4.4.1\n"));
        $this->assertFalse(app(ImapBounceChecker::class)->check()['ok']); // ext-imap missing or not configured → explained, no crash
    }

    public function test_scheduler_command_starts_due_scheduled_campaigns_and_queues_batches(): void
    {
        Queue::fake();
        $this->contact();
        $workflow = app(CampaignWorkflow::class);

        $due = $this->approvedCampaign(['name' => 'Scadentă']);
        $workflow->schedule($due, $this->sender, now()->addMinutes(10));
        $later = $this->approvedCampaign(['name' => 'Viitoare']);
        $workflow->schedule($later, $this->sender, now()->addDays(2));
        $draft = $this->campaign(['name' => 'Ciornă', 'scheduled_at' => now()->subDay()]);

        $this->travel(11)->minutes();
        $this->artisan('email:campaigns-dispatch')->assertSuccessful();

        $this->assertSame(EmailCampaignStatus::Sending, $due->fresh()->status);
        $this->assertSame(EmailCampaignStatus::Scheduled, $later->fresh()->status);
        $this->assertSame(EmailCampaignStatus::Draft, $draft->fresh()->status);
        Queue::assertPushed(SendCampaignBatch::class, fn ($job) => $job->campaignId === $due->id);
        Queue::assertPushed(SendCampaignBatch::class, 1);
        Mail::assertNothingSent();

        // a scheduled campaign whose approval was withdrawn stays put
        $revoked = $this->approvedCampaign(['name' => 'Revocată']);
        $workflow->schedule($revoked, $this->sender, now()->addMinute());
        $revoked->forceFill(['approved_by' => null, 'approved_at' => null])->save();
        $this->travel(5)->minutes();
        $this->artisan('email:campaigns-dispatch')->assertSuccessful();
        $this->assertSame(EmailCampaignStatus::Scheduled, $revoked->fresh()->status);
        $this->assertSame(0, $revoked->sends()->count());
    }
}
