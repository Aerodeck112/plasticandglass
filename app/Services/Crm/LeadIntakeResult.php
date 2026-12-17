<?php

namespace App\Services\Crm;

use App\Models\Appointment;
use App\Models\Customer;
use App\Models\FormSubmission;
use App\Models\Lead;

/** Outcome of LeadIntakeService::handle(). For spam, only `submission` is set. */
final class LeadIntakeResult
{
    /**
     * @param  array<int, string>  $duplicateOf  references of recent leads for the same plate / VIN / e-mail
     */
    public function __construct(
        public readonly FormSubmission $submission,
        public readonly ?Lead $lead = null,
        public readonly ?Customer $customer = null,
        public readonly bool $spam = false,
        public readonly array $duplicateOf = [],
        public readonly ?Appointment $appointment = null,
        public readonly bool $customerCreated = false,
    ) {}
}
