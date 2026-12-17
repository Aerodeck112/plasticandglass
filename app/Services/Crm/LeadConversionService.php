<?php

namespace App\Services\Crm;

use App\Enums\CustomerType;
use App\Models\Customer;
use App\Models\Lead;
use Illuminate\Support\Facades\DB;

/**
 * Converts a lead into a customer: de-duplicates by e-mail / phone, links (or creates) the customer and the vehicle.
 */
class LeadConversionService
{
    /**
     * @param  array<string, mixed>  $data  optional overrides: type, first_name, last_name, company_name, cui, email, phone
     * @return array{customer: Customer, created: bool}
     */
    public function convert(Lead $lead, array $data = []): array
    {
        return DB::transaction(function () use ($lead, $data): array {
            $email = $data['email'] ?? $lead->contact_email;
            $phone = $data['phone'] ?? $lead->contact_phone;

            $customer = $lead->customer ?: Customer::findByContact($email, $phone);
            $created = false;

            if (! $customer) {
                [$first, $last] = $this->splitName((string) $lead->contact_name);
                $type = CustomerType::tryFrom((string) ($data['type'] ?? '')) ?? CustomerType::Person;

                $customer = Customer::query()->create([
                    'type' => $type,
                    'first_name' => $data['first_name'] ?? $first,
                    'last_name' => $data['last_name'] ?? $last,
                    'company_name' => $type === CustomerType::Company ? ($data['company_name'] ?? $lead->contact_name) : null,
                    'cui' => $type === CustomerType::Company ? ($data['cui'] ?? null) : null,
                    'email' => $email,
                    'phone' => $phone,
                    'source' => $lead->source,
                    'assigned_to' => $lead->assigned_to,
                ]);
                $created = true;
            }

            if ((int) $lead->customer_id !== (int) $customer->getKey()) {
                $lead->customer()->associate($customer);
                $lead->save();
            }

            $vehicle = $lead->vehicle;
            if ($vehicle && $vehicle->customer_id === null) {
                $vehicle->customer()->associate($customer);
                $vehicle->save();
            }

            audit('lead.converted_to_customer', $lead, ['customer_id' => $customer->getKey(), 'customer_created' => $created]);

            return ['customer' => $customer, 'created' => $created];
        });
    }

    /** @return array{0: ?string, 1: ?string} */
    protected function splitName(string $name): array
    {
        $parts = preg_split('/\s+/', trim($name), 2) ?: [];

        return [($parts[0] ?? '') !== '' ? $parts[0] : null, $parts[1] ?? null];
    }
}
