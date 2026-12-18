<?php

namespace App\Events;

use App\Models\Lead;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Dispatched when a new lead enters the CRM (public forms, AI chat, API, manual creation in the panel).
 *
 * Staff are notified by App\Services\Crm\NewLeadStaffNotifier: always in-app, and by e-mail unless the dispatcher
 * passes `emailStaff: false` (it sends its own staff e-mail, or the lead was typed in by staff).
 */
class LeadCreated
{
    use Dispatchable, SerializesModels;

    public function __construct(public Lead $lead, public bool $emailStaff = true) {}
}
