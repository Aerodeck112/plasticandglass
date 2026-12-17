<?php

namespace App\Services\Gdpr;

use App\Models\AiConversation;
use App\Models\Appointment;
use App\Models\Attachment;
use App\Models\AuditLog;
use App\Models\Claim;
use App\Models\Communication;
use App\Models\ConsentLog;
use App\Models\Customer;
use App\Models\EmailContact;
use App\Models\EmailSuppression;
use App\Models\FormSubmission;
use App\Models\GdprRequest;
use App\Models\Lead;
use App\Models\Note;
use App\Models\PortalToken;
use App\Models\Prospect;
use App\Models\Quote;
use App\Models\Task;
use App\Models\Vehicle;
use App\Models\WorkOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Relations\Relation;

/**
 * Finds every record that holds personal data of one data subject (a Customer and/or an e-mail address).
 * Single source of truth for both the exporter and the anonymiser, so they can never drift apart.
 *
 * Matching: by `customer_id`, by the customer's / requester's e-mail addresses and phone numbers on snapshot
 * columns (leads.contact_*, ai_conversations.visitor_*), and transitively through leads → quotes / claims /
 * work orders / appointments and their polymorphic children (notes, tasks, attachments, communications).
 */
class PersonalDataLocator
{
    /**
     * @return array{
     *   customer: ?Customer, emails: array<int, string>, phones: array<int, string>,
     *   vehicles: EloquentCollection, leads: EloquentCollection, form_submissions: EloquentCollection,
     *   quotes: EloquentCollection, claims: EloquentCollection, work_orders: EloquentCollection,
     *   appointments: EloquentCollection, communications: EloquentCollection, notes: EloquentCollection,
     *   tasks: EloquentCollection, attachments: EloquentCollection, consents: EloquentCollection,
     *   email_contacts: EloquentCollection, email_suppressions: EloquentCollection,
     *   ai_conversations: EloquentCollection, portal_tokens: EloquentCollection,
     *   gdpr_requests: EloquentCollection, prospects: EloquentCollection, audit_logs: EloquentCollection
     * }
     */
    public function locate(?Customer $customer, ?string $email = null): array
    {
        $emails = $this->unique([$customer?->email, $email], lower: true);
        $phones = $this->unique([$customer?->phone, $customer?->phone_alt]);
        $customerId = $customer?->getKey();

        $leads = Lead::withTrashed()
            ->where(function (Builder $q) use ($customerId, $emails, $phones): void {
                $q->whereRaw('0 = 1');
                $this->orCustomer($q, $customerId);

                if ($emails) {
                    $q->orWhereIn('contact_email', $emails);
                }

                if ($phones && $customerId) {
                    $q->orWhere(fn (Builder $q) => $q->whereNull('customer_id')->whereIn('contact_phone', $phones));
                }
            })->get();
        $leadIds = $leads->modelKeys();

        $claims = Claim::withTrashed()
            ->where(function (Builder $q) use ($customerId, $leadIds): void {
                $q->whereRaw('0 = 1');
                $this->orCustomer($q, $customerId);
                $this->orOrphanIn($q, 'lead_id', $leadIds);
            })->get();
        $claimIds = $claims->modelKeys();

        $quotes = Quote::query()
            ->where(function (Builder $q) use ($customerId, $leadIds, $claimIds): void {
                $q->whereRaw('0 = 1');
                $this->orCustomer($q, $customerId);
                $this->orOrphanIn($q, 'lead_id', $leadIds);
                $this->orOrphanIn($q, 'claim_id', $claimIds);
            })->with(['items', 'versions'])->get();
        $quoteIds = $quotes->modelKeys();

        $workOrders = WorkOrder::query()
            ->where(function (Builder $q) use ($customerId, $leadIds, $claimIds, $quoteIds): void {
                $q->whereRaw('0 = 1');
                $this->orCustomer($q, $customerId);
                $this->orOrphanIn($q, 'lead_id', $leadIds);
                $this->orOrphanIn($q, 'claim_id', $claimIds);
                $this->orOrphanIn($q, 'quote_id', $quoteIds);
            })->with('items')->get();
        $workOrderIds = $workOrders->modelKeys();

        $appointments = Appointment::query()
            ->where(function (Builder $q) use ($customerId, $leadIds, $workOrderIds): void {
                $q->whereRaw('0 = 1');
                $this->orCustomer($q, $customerId);
                $this->orOrphanIn($q, 'lead_id', $leadIds);
                $this->orOrphanIn($q, 'work_order_id', $workOrderIds);
            })->get();

        // Vehicles of the customer + ownerless vehicles referenced only by the subject's records.
        $referencedVehicleIds = collect([$leads, $claims, $quotes, $workOrders, $appointments])
            ->flatMap(fn ($set) => $set->pluck('vehicle_id'))->filter()->unique()->values()->all();

        $vehicles = Vehicle::withTrashed()
            ->where(function (Builder $q) use ($customerId, $referencedVehicleIds): void {
                $q->whereRaw('0 = 1');
                $this->orCustomer($q, $customerId);
                $this->orOrphanIn($q, 'id', $referencedVehicleIds);
            })->get();

        $submissions = FormSubmission::query()
            ->where(function (Builder $q) use ($customerId, $leadIds, $emails): void {
                $q->whereRaw('0 = 1');
                $this->orCustomer($q, $customerId);
                $this->orOrphanIn($q, 'lead_id', $leadIds);

                // LIKE is only a pre-filter (`_`/`%` act as wildcards); exact containment is checked below.
                foreach ($emails as $address) {
                    $q->orWhere('payload', 'like', '%'.$address.'%');
                }
            })->get()
            ->filter(function (FormSubmission $submission) use ($customerId, $leadIds, $emails): bool {
                if (($customerId && (int) $submission->customer_id === (int) $customerId)
                    || ($submission->customer_id === null && in_array($submission->lead_id, $leadIds, false) && $submission->lead_id !== null)) {
                    return true;
                }

                $raw = mb_strtolower((string) json_encode($submission->payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

                foreach ($emails as $address) {
                    if (str_contains($raw, '"'.$address.'"')) {
                        return true;
                    }
                }

                return false;
            })->values();

        $aiConversations = AiConversation::query()
            ->where(function (Builder $q) use ($leadIds, $emails): void {
                $q->whereRaw('0 = 1');

                if ($leadIds) {
                    $q->orWhereIn('lead_id', $leadIds);
                }

                if ($emails) {
                    $q->orWhereIn('visitor_email', $emails);
                }
            })->with('messages')->get();

        $emailContacts = EmailContact::query()
            ->where(function (Builder $q) use ($customerId, $emails): void {
                $q->whereRaw('0 = 1');
                $this->orCustomer($q, $customerId);

                if ($emails) {
                    $q->orWhereIn('email', $emails);
                }
            })->with('lists')->get();

        $gdprRequests = GdprRequest::query()
            ->where(function (Builder $q) use ($customerId, $emails): void {
                $q->whereRaw('0 = 1');
                $this->orCustomer($q, $customerId);

                if ($emails) {
                    $q->orWhereIn('email', $emails);
                }
            })->get();

        // Polymorphic parents: every located record that can own notes / tasks / attachments / communications.
        $parents = [];

        foreach ([
            Customer::class => $customerId ? [$customerId] : [],
            Vehicle::class => $vehicles->modelKeys(),
            Lead::class => $leadIds,
            Quote::class => $quoteIds,
            Claim::class => $claimIds,
            WorkOrder::class => $workOrderIds,
            Appointment::class => $appointments->modelKeys(),
            FormSubmission::class => $submissions->modelKeys(),
            EmailContact::class => $emailContacts->modelKeys(),
            AiConversation::class => $aiConversations->modelKeys(),
            GdprRequest::class => $gdprRequests->modelKeys(),
        ] as $class => $ids) {
            if ($ids !== []) {
                $parents[Relation::getMorphAlias($class)] = $ids;
            }
        }

        $attachments = Attachment::withTrashed()->where(fn (Builder $q) => $this->morphIn($q, 'attachable', $parents))->get();

        $parentsWithAttachments = $parents;

        if ($attachments->isNotEmpty()) {
            $parentsWithAttachments[Relation::getMorphAlias(Attachment::class)] = $attachments->modelKeys();
        }

        return [
            'customer' => $customer,
            'emails' => $emails,
            'phones' => $phones,
            'vehicles' => $vehicles,
            'leads' => $leads,
            'form_submissions' => $submissions,
            'quotes' => $quotes,
            'claims' => $claims,
            'work_orders' => $workOrders,
            'appointments' => $appointments,
            'communications' => Communication::query()->where(function (Builder $q) use ($customerId, $parents): void {
                $this->morphIn($q, 'related', $parents);
                $this->orCustomer($q, $customerId);
            })->get(),
            'notes' => Note::query()->where(fn (Builder $q) => $this->morphIn($q, 'notable', $parents))->get(),
            'tasks' => Task::query()->where(fn (Builder $q) => $this->morphIn($q, 'taskable', $parents))->get(),
            'attachments' => $attachments,
            'consents' => ConsentLog::query()->where(function (Builder $q) use ($parents, $emails): void {
                $this->morphIn($q, 'subject', $parents);

                if ($emails) {
                    $q->orWhereIn('email', $emails);
                }
            })->get(),
            'email_contacts' => $emailContacts,
            'email_suppressions' => $emails ? EmailSuppression::query()->whereIn('email', $emails)->get() : new EloquentCollection,
            'ai_conversations' => $aiConversations,
            'portal_tokens' => $customerId ? PortalToken::query()->where('customer_id', $customerId)->get() : new EloquentCollection,
            'gdpr_requests' => $gdprRequests,
            'prospects' => $customerId ? Prospect::query()->where('customer_id', $customerId)->get() : new EloquentCollection,
            'audit_logs' => AuditLog::query()->where(fn (Builder $q) => $this->morphIn($q, 'subject', $parentsWithAttachments))->get(),
        ];
    }

    /**
     * Best matching customer for an e-mail address (not anonymised), or null.
     */
    public function customerForEmail(?string $email): ?Customer
    {
        return filled($email) ? Customer::findByContact($email, null) : null;
    }

    protected function orCustomer(Builder $q, ?int $customerId): void
    {
        if ($customerId) {
            $q->orWhere('customer_id', $customerId);
        }
    }

    /**
     * Records reached through a parent count only when they are not explicitly owned by ANOTHER customer.
     *
     * @param  array<int, int|string>  $ids
     */
    protected function orOrphanIn(Builder $q, string $column, array $ids): void
    {
        if ($ids === []) {
            return;
        }

        $q->orWhere(fn (Builder $q) => $q->whereNull('customer_id')->whereIn($column, $ids));
    }

    /**
     * @param  array<string, array<int, int|string>>  $parents  morph alias => ids
     */
    protected function morphIn(Builder $q, string $morph, array $parents): void
    {
        $q->whereRaw('0 = 1');

        foreach ($parents as $alias => $ids) {
            $q->orWhere(fn (Builder $q) => $q->where($morph.'_type', $alias)->whereIn($morph.'_id', $ids));
        }
    }

    /**
     * @param  array<int, ?string>  $values
     * @return array<int, string>
     */
    protected function unique(array $values, bool $lower = false): array
    {
        $out = [];

        foreach ($values as $value) {
            $value = trim((string) $value);

            if ($value !== '') {
                $value = $lower ? mb_strtolower($value) : $value;
                $out[$value] = $value;
            }
        }

        return array_values($out);
    }
}
