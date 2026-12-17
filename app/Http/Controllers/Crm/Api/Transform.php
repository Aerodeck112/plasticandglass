<?php

namespace App\Http\Controllers\Crm\Api;

use App\Models\Appointment;
use App\Models\Claim;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\Quote;
use App\Models\QuoteItem;
use App\Models\Vehicle;

/**
 * Explicit (whitelisted) JSON shapes of the API v1 – no model is ever serialised wholesale, so token hashes,
 * internal notes or new columns can not leak by accident.
 */
class Transform
{
    /** @return array<string, mixed> */
    public static function lead(Lead $lead): array
    {
        return [
            'id' => $lead->id,
            'reference' => $lead->reference,
            'type' => $lead->type?->value,
            'title' => $lead->title,
            'description' => $lead->description,
            'stage' => $lead->stage ? ['id' => $lead->stage->id, 'key' => $lead->stage->key, 'name' => $lead->stage->name] : null,
            'source' => $lead->source,
            'priority' => $lead->priority?->value,
            'estimated_value' => $lead->estimated_value,
            'via_insurance' => (bool) $lead->via_insurance,
            'contact_name' => $lead->contact_name,
            'contact_email' => $lead->contact_email,
            'contact_phone' => $lead->contact_phone,
            'customer_id' => $lead->customer_id,
            'vehicle_id' => $lead->vehicle_id,
            'service_id' => $lead->service_id,
            'assigned_to' => $lead->assigned_to,
            'lost_reason' => $lead->lost_reason,
            'contacted_at' => $lead->contacted_at?->toIso8601String(),
            'closed_at' => $lead->closed_at?->toIso8601String(),
            'created_at' => $lead->created_at?->toIso8601String(),
            'updated_at' => $lead->updated_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public static function customer(Customer $customer): array
    {
        return [
            'id' => $customer->id,
            'type' => $customer->type?->value,
            'display_name' => $customer->display_name,
            'first_name' => $customer->first_name,
            'last_name' => $customer->last_name,
            'company_name' => $customer->company_name,
            'cui' => $customer->cui,
            'email' => $customer->email,
            'phone' => $customer->phone,
            'city' => $customer->city,
            'county' => $customer->county,
            'is_active' => (bool) $customer->is_active,
            'created_at' => $customer->created_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public static function vehicle(Vehicle $vehicle): array
    {
        return [
            'id' => $vehicle->id,
            'customer_id' => $vehicle->customer_id,
            'make' => $vehicle->make,
            'model' => $vehicle->model,
            'year' => $vehicle->year,
            'plate' => $vehicle->plate,
            'vin' => $vehicle->vin,
            'color' => $vehicle->color,
            'fuel' => $vehicle->fuel,
            'mileage' => $vehicle->mileage,
            'created_at' => $vehicle->created_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public static function quote(Quote $quote, bool $withItems = false): array
    {
        $data = [
            'id' => $quote->id,
            'number' => $quote->number,
            'status' => $quote->status?->value,
            'version' => $quote->version,
            'title' => $quote->title,
            'lead_id' => $quote->lead_id,
            'customer_id' => $quote->customer_id,
            'vehicle_id' => $quote->vehicle_id,
            'claim_id' => $quote->claim_id,
            'currency' => $quote->currency,
            'subtotal' => $quote->subtotal,
            'discount_total' => $quote->discount_total,
            'vat_rate' => $quote->vat_rate,
            'vat_total' => $quote->vat_total,
            'total' => $quote->total,
            'valid_until' => $quote->valid_until?->toDateString(),
            'sent_at' => $quote->sent_at?->toIso8601String(),
            'accepted_at' => $quote->accepted_at?->toIso8601String(),
            'rejected_at' => $quote->rejected_at?->toIso8601String(),
            'created_at' => $quote->created_at?->toIso8601String(),
        ];

        if ($withItems) {
            $data['items'] = $quote->items->map(fn (QuoteItem $item): array => [
                'type' => $item->type?->value,
                'description' => $item->description,
                'quantity' => $item->quantity,
                'unit' => $item->unit,
                'unit_price' => $item->unit_price,
                'discount_percent' => $item->discount_percent,
                'vat_rate' => $item->vat_rate,
                'line_total' => $item->line_total,
            ])->all();
        }

        return $data;
    }

    /** @return array<string, mixed> */
    public static function appointment(Appointment $appointment): array
    {
        return [
            'id' => $appointment->id,
            'title' => $appointment->title,
            'description' => $appointment->description,
            'starts_at' => $appointment->starts_at?->toIso8601String(),
            'ends_at' => $appointment->ends_at?->toIso8601String(),
            'all_day' => (bool) $appointment->all_day,
            'status' => $appointment->status?->value,
            'customer_id' => $appointment->customer_id,
            'vehicle_id' => $appointment->vehicle_id,
            'lead_id' => $appointment->lead_id,
            'service_id' => $appointment->service_id,
            'assigned_to' => $appointment->assigned_to,
            'department_id' => $appointment->department_id,
            'resource_id' => $appointment->resource_id,
            'created_at' => $appointment->created_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public static function claim(Claim $claim, bool $withDocuments = false): array
    {
        $data = [
            'id' => $claim->id,
            'number' => $claim->number,
            'status' => $claim->status?->value,
            'insurance_type' => $claim->insurance_type?->value,
            'insurer' => $claim->insurer_display_name,
            'insurer_claim_number' => $claim->insurer_claim_number,
            'policy_number' => $claim->policy_number,
            'event_date' => $claim->event_date?->toDateString(),
            'customer_id' => $claim->customer_id,
            'vehicle_id' => $claim->vehicle_id,
            'lead_id' => $claim->lead_id,
            'assigned_to' => $claim->assigned_to,
            'deadline_at' => $claim->deadline_at?->toIso8601String(),
            'estimated_value' => $claim->estimated_value,
            'approved_value' => $claim->approved_value,
            'created_at' => $claim->created_at?->toIso8601String(),
        ];

        if ($withDocuments) {
            $data['missing_required_documents'] = $claim->missingRequiredDocuments()->pluck('key')->values()->all();
        }

        return $data;
    }
}
