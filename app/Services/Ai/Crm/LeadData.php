<?php

namespace App\Services\Ai\Crm;

use App\Models\Lead;

/**
 * The minimal view of a lead that may be sent to the AI provider.
 *
 * Sent: reference, type, title, description, stage, priority, source, age, estimated value, insurance flag,
 * service title, vehicle make/model/year, contact name (pseudonymised unless "ai.send_pii" is on).
 * Never sent: e-mail address, phone number, licence plate, VIN, address, attachments, communication bodies.
 */
class LeadData
{
    /**
     * @return array<string, mixed>
     */
    public static function forModel(Lead $lead): array
    {
        $lead->loadMissing(['stage', 'service', 'vehicle', 'customer']);

        return array_filter([
            'reference' => $lead->reference,
            'type' => $lead->type?->label(),
            'title' => $lead->title,
            'description' => $lead->description ? mb_substr((string) $lead->description, 0, 1500) : null,
            'stage' => $lead->stage?->name,
            'priority' => $lead->priority?->label(),
            'source' => $lead->source,
            'created_at' => $lead->created_at?->format('d.m.Y'),
            'age_days' => $lead->created_at ? (int) $lead->created_at->diffInDays(now()) : null,
            'contacted' => $lead->contacted_at !== null,
            'contacted_at' => $lead->contacted_at?->format('d.m.Y'),
            'due_at' => $lead->due_at?->format('d.m.Y'),
            'estimated_value' => $lead->estimated_value !== null ? (float) $lead->estimated_value : null,
            'via_insurance' => (bool) $lead->via_insurance,
            'service' => $lead->service?->title,
            'vehicle' => $lead->vehicle ? trim(implode(' ', array_filter([$lead->vehicle->make, $lead->vehicle->model, $lead->vehicle->year]))) : null,
            'contact_name' => $lead->contact_display_name,
            'has_email' => (bool) ($lead->contact_email ?: $lead->customer?->email),
            'has_phone' => (bool) ($lead->contact_phone ?: $lead->customer?->phone),
            'closed' => $lead->isClosed(),
        ], fn ($value) => $value !== null && $value !== '');
    }

    /**
     * Personal values that can appear in the lead's free text – registered with the pseudonymiser.
     *
     * @return array<string, array<int, string|null>>
     */
    public static function pii(Lead $lead): array
    {
        $lead->loadMissing(['vehicle', 'customer']);

        return [
            'name' => array_filter([
                $lead->contact_name,
                $lead->customer?->full_name,
                $lead->customer?->first_name,
                $lead->customer?->last_name,
                $lead->customer?->isCompany() ? null : $lead->customer?->display_name,
            ]),
            'email' => array_filter([$lead->contact_email, $lead->customer?->email]),
            'phone' => array_filter([$lead->contact_phone, $lead->customer?->phone, $lead->customer?->phone_alt]),
            'plate' => array_filter([$lead->vehicle?->plate]),
            'vin' => array_filter([$lead->vehicle?->vin]),
        ];
    }

    public static function find(string $reference): ?Lead
    {
        $reference = trim($reference);

        if ($reference === '') {
            return null;
        }

        return Lead::query()->where('reference', $reference)->first()
            ?? (ctype_digit($reference) ? Lead::query()->find((int) $reference) : null);
    }

    /**
     * One deterministic Romanian line for lists.
     */
    public static function line(Lead $lead): string
    {
        $lead->loadMissing('stage');

        return sprintf(
            '%s – %s (%s, %s, %s)',
            $lead->reference,
            $lead->title ?: $lead->type?->label(),
            $lead->stage?->name ?? '—',
            __('ai.crm.age_days', ['days' => $lead->created_at ? (int) $lead->created_at->diffInDays(now()) : 0]),
            $lead->contacted_at ? __('ai.crm.contacted') : __('ai.crm.uncontacted'),
        );
    }
}
