<?php

namespace Tests\Feature\Growth;

use App\Enums\EmailCampaignStatus;
use App\Models\EmailCampaign;
use App\Models\EmailContact;
use App\Models\EmailList;
use App\Models\User;

abstract class EmailMarketingTestCase extends GrowthTestCase
{
    protected EmailList $list;

    protected User $author;

    protected User $approver;

    protected User $sender;

    protected function setUp(): void
    {
        parent::setUp();

        settings()->set('company.name', 'Plastic and Glass');
        settings()->set('company.address', 'Str. Test nr. 1');
        settings()->set('mail.marketing_from_address', 'marketing@plasticandglass.example');
        config(['mail.mailers.marketing' => ['transport' => 'array'], 'mail.mailers.transactional' => ['transport' => 'array']]);

        $this->list = EmailList::factory()->create(['name' => 'Newsletter']);
        $this->author = $this->userWithPermissions(['email_marketing.view', 'email_marketing.create', 'email_marketing.update']);
        $this->approver = $this->userWithPermissions(['email_marketing.view', 'email_marketing.approve']);
        $this->sender = $this->userWithPermissions(['email_marketing.view', 'email_marketing.update', 'email_marketing.send']);
    }

    protected function contact(array $attributes = []): EmailContact
    {
        $contact = EmailContact::factory()->create($attributes);
        $contact->lists()->attach($this->list);

        return $contact;
    }

    protected function campaign(array $attributes = []): EmailCampaign
    {
        return EmailCampaign::factory()->create($attributes + [
            'name' => 'Campanie',
            'subject' => 'Salut {{prenume}}',
            'html' => '<p>Bună, {{prenume}}!</p><p><a href="https://www.plasticandglass.example/oferta?a=1&amp;b=2">Vezi oferta</a></p>',
            'list_id' => $this->list->id,
            'created_by' => $this->author->id,
        ]);
    }

    protected function approvedCampaign(array $attributes = []): EmailCampaign
    {
        return $this->campaign($attributes + [
            'status' => EmailCampaignStatus::Approved,
            'approved_by' => $this->approver->id,
            'approved_at' => now(),
        ]);
    }
}
