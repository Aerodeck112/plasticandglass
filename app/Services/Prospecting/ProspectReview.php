<?php

namespace App\Services\Prospecting;

use App\Enums\ConsentBasis;
use App\Enums\ContactEligibility;
use App\Enums\CustomerType;
use App\Enums\EmailContactStatus;
use App\Enums\LeadType;
use App\Enums\ProspectStatus;
use App\Models\Customer;
use App\Models\EmailContact;
use App\Models\EmailList;
use App\Models\EmailSuppression;
use App\Models\Lead;
use App\Models\Prospect;
use App\Models\User;
use App\Services\EmailMarketing\SubscriptionManager;
use App\Services\Prospecting\Support\TextNormalizer;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Human review of a prospect. Nothing here sends a message: approving a prospect only makes it *eligible* for
 * manual follow-up, conversion or (with an explicit legal-basis choice) for an e-mail list.
 */
class ProspectReview
{
    /** Legal bases an admin may choose when adding a B2B prospect to an e-mail list. */
    public const LIST_BASES = [ConsentBasis::B2bLegitimateInterest, ConsentBasis::Consent];

    public function __construct(protected SubscriptionManager $subscriptions) {}

    public function approve(Prospect $prospect, User $user): void
    {
        $this->authorize($user, 'prospects.approve');

        if (in_array($prospect->status, [ProspectStatus::DoNotContact, ProspectStatus::Converted], true)) {
            throw new DomainException((string) __('growth.review.errors.locked', ['status' => $prospect->status->label()]));
        }

        $prospect->forceFill(['status' => ProspectStatus::Approved, 'reviewed_by' => $user->getKey(), 'reviewed_at' => now()])->save();
        audit('prospect.approved', $prospect);
    }

    public function reject(Prospect $prospect, User $user, ?string $reason = null): void
    {
        $this->authorize($user, 'prospects.approve');

        if (in_array($prospect->status, [ProspectStatus::DoNotContact, ProspectStatus::Converted], true)) {
            throw new DomainException((string) __('growth.review.errors.locked', ['status' => $prospect->status->label()]));
        }

        $prospect->forceFill(['status' => ProspectStatus::Rejected, 'reviewed_by' => $user->getKey(), 'reviewed_at' => now()])->save();

        if (filled($reason)) {
            $prospect->crmNotes()->create(['user_id' => $user->getKey(), 'body' => (string) __('growth.review.rejected_note', ['reason' => trim((string) $reason)])]);
        }

        audit('prospect.rejected', $prospect, ['reason' => $reason]);
    }

    /**
     * "Do not contact": final. The address goes on the suppression list, so no campaign can ever reach it.
     */
    public function doNotContact(Prospect $prospect, User $user, ?string $reason = null): void
    {
        $this->authorize($user, 'prospects.update');

        DB::transaction(function () use ($prospect, $user, $reason): void {
            if (filled($prospect->general_email)) {
                $this->subscriptions->suppress($prospect->general_email, 'do_not_contact', 'prospect:'.$prospect->getKey());
            }

            $prospect->forceFill([
                'status' => ProspectStatus::DoNotContact,
                'contact_eligibility' => ContactEligibility::Blocked,
                'reviewed_by' => $user->getKey(),
                'reviewed_at' => now(),
            ])->save();

            if (filled($reason)) {
                $prospect->crmNotes()->create(['user_id' => $user->getKey(), 'body' => (string) __('growth.review.dnc_note', ['reason' => trim((string) $reason)])]);
            }
        });

        audit('prospect.do_not_contact', $prospect);
    }

    /**
     * Turn an approved prospect into a customer (company) and an open B2B lead. An existing customer with the
     * same CUI or e-mail is reused instead of creating a duplicate.
     *
     * @return array{customer: Customer, lead: Lead, customer_created: bool}
     */
    public function convert(Prospect $prospect, User $user): array
    {
        $this->authorize($user, 'prospects.approve');

        foreach (['customers.create', 'leads.create'] as $permission) {
            $this->authorize($user, $permission);
        }

        if (! in_array($prospect->status, [ProspectStatus::Approved, ProspectStatus::Contacted, ProspectStatus::Replied], true)) {
            throw new DomainException((string) __('growth.review.errors.convert_status'));
        }

        return DB::transaction(function () use ($prospect, $user): array {
            $customer = $this->matchCustomer($prospect);
            $created = false;

            if (! $customer) {
                $created = true;
                $customer = Customer::query()->create([
                    'type' => CustomerType::Company,
                    'company_name' => $prospect->legal_name ?: $prospect->company_name,
                    'cui' => $prospect->cui,
                    'email' => $prospect->general_email,
                    'phone' => $prospect->phone,
                    'address' => $prospect->address,
                    'city' => $prospect->locality,
                    'county' => $prospect->county,
                    'source' => 'b2b_prospecting',
                    'assigned_to' => $user->getKey(),
                ]);
            }

            $lead = Lead::query()->create([
                'customer_id' => $customer->getKey(),
                'type' => LeadType::B2b,
                'title' => (string) __('growth.review.lead_title', ['company' => $prospect->company_name]),
                'description' => trim(implode("\n\n", array_filter([$prospect->opportunity_reason, $prospect->notes]))) ?: null,
                'source' => 'b2b_prospecting',
                'source_detail' => $prospect->source_key,
                'assigned_to' => $user->getKey(),
                'contact_name' => $prospect->company_name,
                'contact_email' => $prospect->general_email,
                'contact_phone' => $prospect->phone,
            ]);

            $prospect->forceFill(['status' => ProspectStatus::Converted, 'customer_id' => $customer->getKey()])->save();
            audit('prospect.converted', $prospect, ['customer_id' => $customer->getKey(), 'lead_id' => $lead->getKey(), 'customer_created' => $created]);

            return ['customer' => $customer, 'lead' => $lead, 'customer_created' => $created];
        });
    }

    /**
     * Why this prospect cannot be added to an e-mail list (null = it can).
     */
    public function listBlocker(Prospect $prospect): ?string
    {
        return match (true) {
            blank($prospect->general_email) => (string) __('growth.review.errors.no_email'),
            $prospect->status !== ProspectStatus::Approved => (string) __('growth.review.errors.not_approved'),
            $prospect->contact_eligibility !== ContactEligibility::EligibleB2bGeneric => (string) __('growth.review.errors.not_eligible'),
            EmailSuppression::isSuppressed($prospect->general_email) => (string) __('growth.review.errors.suppressed'),
            default => null,
        };
    }

    /**
     * Add an approved, eligible prospect to an e-mail list. Requires an explicit legal basis, a description of
     * where that basis comes from and the ticked confirmation. Adding to a list sends nothing.
     */
    public function addToList(Prospect $prospect, EmailList $list, ConsentBasis $basis, string $basisSource, bool $confirmed, User $user): EmailContact
    {
        $this->authorize($user, 'prospects.approve');
        $this->authorize($user, 'email_marketing.create');

        if ($blocker = $this->listBlocker($prospect)) {
            throw new DomainException($blocker);
        }

        if (! in_array($basis, self::LIST_BASES, true)) {
            throw new DomainException((string) __('growth.review.errors.basis'));
        }

        if (! $confirmed || trim($basisSource) === '') {
            throw new DomainException((string) __('growth.review.errors.confirmation'));
        }

        return DB::transaction(function () use ($prospect, $list, $basis, $basisSource, $user): EmailContact {
            $contact = EmailContact::query()->where('email', mb_strtolower(trim((string) $prospect->general_email)))->first();

            if ($contact && in_array($contact->status, [EmailContactStatus::Unsubscribed, EmailContactStatus::Bounced, EmailContactStatus::Complained], true)) {
                // Never re-subscribe somebody who opted out or whose address failed.
                throw new DomainException((string) __('growth.review.errors.opted_out'));
            }

            $contact ??= new EmailContact(['email' => $prospect->general_email]);
            $contact->fill([
                'company' => $prospect->company_name,
                'locality' => $prospect->locality,
                'prospect_id' => $prospect->getKey(),
                'status' => EmailContactStatus::Subscribed,
                'consent_basis' => $basis,
                'consent_at' => now(),
                'consent_source' => mb_substr(trim($basisSource), 0, 255),
            ])->save();

            $contact->lists()->syncWithoutDetaching([$list->getKey()]);

            audit('prospect.added_to_list', $prospect, [
                'list_id' => $list->getKey(), 'contact_id' => $contact->getKey(), 'basis' => $basis->value, 'basis_source' => $basisSource, 'confirmed_by' => $user->getKey(),
            ]);

            return $contact;
        });
    }

    protected function matchCustomer(Prospect $prospect): ?Customer
    {
        if ($prospect->customer_id && ($customer = Customer::query()->find($prospect->customer_id))) {
            return $customer;
        }

        $cui = TextNormalizer::cuiDigits($prospect->cui);

        if ($cui !== '') {
            $match = Customer::query()->where('cui', 'like', '%'.$cui.'%')->limit(50)->get()
                ->first(fn (Customer $c) => TextNormalizer::cuiDigits($c->cui) === $cui);

            if ($match) {
                return $match;
            }
        }

        return filled($prospect->general_email)
            ? Customer::query()->where('email', mb_strtolower(trim((string) $prospect->general_email)))->first()
            : null;
    }

    protected function authorize(User $user, string $permission): void
    {
        if (! $user->can($permission)) {
            throw new DomainException((string) __('growth.review.errors.forbidden'));
        }
    }
}
