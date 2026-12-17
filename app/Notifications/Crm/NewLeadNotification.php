<?php

namespace App\Notifications\Crm;

use App\Filament\Resources\Crm\Leads\LeadResource;
use App\Models\Lead;

/**
 * Sent to every active user with `leads.view` when a new lead is created (event App\Events\LeadCreated).
 */
class NewLeadNotification extends CrmAlertNotification
{
    public function __construct(public Lead $lead)
    {
        parent::__construct(
            title: __('crm.notifications.new_lead_title', ['reference' => $lead->reference]),
            body: trim(($lead->contact_display_name ?: '').' – '.$lead->title, ' –'),
            url: LeadResource::getUrl('view', ['record' => $lead], panel: 'admin'),
            icon: 'heroicon-o-inbox-arrow-down',
            color: 'success',
            kind: 'new_lead',
        );
    }
}
