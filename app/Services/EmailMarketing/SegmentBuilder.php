<?php

namespace App\Services\EmailMarketing;

use App\Enums\ConsentBasis;
use App\Enums\EmailContactStatus;
use App\Models\EmailCampaign;
use App\Models\EmailContact;
use Illuminate\Database\Eloquent\Builder;

/**
 * Builds the recipient query of a campaign from its list + segment definition (stored as JSON on the campaign).
 *
 * Segment keys (all optional, combined with AND):
 *   statuses[]            EmailContactStatus values
 *   consent_bases[]       ConsentBasis values
 *   audience              "customers" | "prospects"
 *   customer_type         "person" | "company"
 *   has_vehicle           bool – linked customer has at least one vehicle
 *   has_service_history   bool – linked customer has at least one work order
 *   localities[]          contact / customer / prospect locality (exact, case-insensitive)
 *   prospect_industries[] industry category keys
 *   prospect_min_score    0–100
 *   tags[]                contact has ANY of the tags
 *
 * The segment only narrows the audience; legal eligibility is decided later, per contact, by RecipientEligibility.
 */
class SegmentBuilder
{
    public const KEYS = ['statuses', 'consent_bases', 'audience', 'customer_type', 'has_vehicle', 'has_service_history', 'localities', 'prospect_industries', 'prospect_min_score', 'tags'];

    /**
     * @param  array<string, mixed>|null  $segment
     * @return Builder<EmailContact>
     */
    public function query(?int $listId, ?array $segment): Builder
    {
        $segment = $this->normalize($segment);
        $query = EmailContact::query();

        if ($listId === null) {
            return $query->whereRaw('1 = 0'); // a campaign without a list has no audience
        }

        $query->whereHas('lists', fn (Builder $q) => $q->where('email_lists.id', $listId));

        if ($segment['statuses'] !== []) {
            $query->whereIn('status', $segment['statuses']);
        }

        if ($segment['consent_bases'] !== []) {
            $query->whereIn('consent_basis', $segment['consent_bases']);
        }

        if ($segment['audience'] === 'customers') {
            $query->whereNotNull('customer_id');
        } elseif ($segment['audience'] === 'prospects') {
            $query->whereNotNull('prospect_id');
        }

        if ($segment['customer_type'] !== null) {
            $query->whereHas('customer', fn (Builder $q) => $q->where('type', $segment['customer_type']));
        }

        if ($segment['has_vehicle'] !== null) {
            $segment['has_vehicle']
                ? $query->whereHas('customer.vehicles')
                : $query->whereDoesntHave('customer.vehicles');
        }

        if ($segment['has_service_history'] !== null) {
            $segment['has_service_history']
                ? $query->whereHas('customer.workOrders')
                : $query->whereDoesntHave('customer.workOrders');
        }

        if ($segment['localities'] !== []) {
            $localities = array_map('mb_strtolower', $segment['localities']);

            $query->where(function (Builder $q) use ($localities): void {
                $q->whereIn(\DB::raw('LOWER(email_contacts.locality)'), $localities)
                    ->orWhereHas('customer', fn (Builder $c) => $c->whereIn(\DB::raw('LOWER(city)'), $localities))
                    ->orWhereHas('prospect', fn (Builder $p) => $p->whereIn(\DB::raw('LOWER(locality)'), $localities));
            });
        }

        if ($segment['prospect_industries'] !== []) {
            $query->whereHas('prospect', fn (Builder $q) => $q->whereIn('industry_category', $segment['prospect_industries']));
        }

        if ($segment['prospect_min_score'] !== null) {
            $query->whereHas('prospect', fn (Builder $q) => $q->where('score', '>=', $segment['prospect_min_score']));
        }

        if ($segment['tags'] !== []) {
            $query->where(function (Builder $q) use ($segment): void {
                foreach ($segment['tags'] as $tag) {
                    $q->orWhereJsonContains('tags', $tag);
                }
            });
        }

        return $query;
    }

    /**
     * @return Builder<EmailContact>
     */
    public function forCampaign(EmailCampaign $campaign): Builder
    {
        return $this->query($campaign->list_id, $campaign->segment);
    }

    /**
     * Live preview numbers: contacts matched by the segment and how many of them are currently mailable.
     *
     * @param  array<string, mixed>|null  $segment
     * @return array{matched: int, mailable: int}
     */
    public function preview(?int $listId, ?array $segment): array
    {
        $query = $this->query($listId, $segment);

        return [
            'matched' => (clone $query)->count(),
            'mailable' => (clone $query)->mailable()->count(),
        ];
    }

    /**
     * Keep only known keys with clean values (the JSON comes from a form, but may also be edited by hand).
     *
     * @param  array<string, mixed>|null  $segment
     * @return array{statuses: array<int, string>, consent_bases: array<int, string>, audience: ?string, customer_type: ?string, has_vehicle: ?bool, has_service_history: ?bool, localities: array<int, string>, prospect_industries: array<int, string>, prospect_min_score: ?int, tags: array<int, string>}
     */
    public function normalize(?array $segment): array
    {
        $segment ??= [];
        $strings = fn (string $key): array => array_values(array_unique(array_filter(
            array_map(fn ($v) => is_scalar($v) ? trim((string) $v) : '', (array) ($segment[$key] ?? [])),
            fn (string $v) => $v !== '',
        )));
        $bool = fn (string $key): ?bool => match (true) {
            ! array_key_exists($key, $segment), $segment[$key] === null, $segment[$key] === '' => null,
            default => filter_var($segment[$key], FILTER_VALIDATE_BOOLEAN),
        };

        return [
            'statuses' => array_values(array_intersect($strings('statuses'), EmailContactStatus::values())),
            'consent_bases' => array_values(array_intersect($strings('consent_bases'), ConsentBasis::values())),
            'audience' => in_array($segment['audience'] ?? null, ['customers', 'prospects'], true) ? $segment['audience'] : null,
            'customer_type' => in_array($segment['customer_type'] ?? null, ['person', 'company'], true) ? $segment['customer_type'] : null,
            'has_vehicle' => $bool('has_vehicle'),
            'has_service_history' => $bool('has_service_history'),
            'localities' => $strings('localities'),
            'prospect_industries' => $strings('prospect_industries'),
            'prospect_min_score' => is_numeric($segment['prospect_min_score'] ?? null) ? max(0, min(100, (int) $segment['prospect_min_score'])) : null,
            'tags' => $strings('tags'),
        ];
    }
}
