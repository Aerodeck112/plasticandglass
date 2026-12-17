<?php

namespace App\Filament\Resources\Crm\Shared;

/**
 * Every communication with a customer, whatever record (lead, quote, claim…) it was logged on.
 */
class CustomerCommunicationsRelationManager extends CommunicationsRelationManager
{
    protected static string $relationship = 'customerCommunications';
}
