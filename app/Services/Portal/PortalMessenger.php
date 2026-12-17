<?php

namespace App\Services\Portal;

use App\Enums\CommunicationChannel;
use App\Enums\CommunicationDirection;
use App\Mail\Portal\PortalMessageNotificationMail;
use App\Models\Communication;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;

/**
 * Portal message thread, stored as Communication rows with channel `portal` (direction in = customer, out = staff).
 *
 * For the CRM (communications log):
 *   app(PortalMessenger::class)->sendToCustomer($customer, 'Mașina este gata.', $lead, auth()->user());
 * stores the message and e-mails the customer a notification with a portal link – the message body is never
 * put in the e-mail.
 */
class PortalMessenger
{
    public function __construct(protected PortalAccessLinks $links, protected PortalStaffNotifier $staff) {}

    public function sendToCustomer(Customer $customer, string $body, ?Model $related = null, ?User $by = null, bool $notify = true): Communication
    {
        $message = $this->store($customer, $body, CommunicationDirection::Out, $related, $by);

        if ($notify && filled($customer->email) && ! $customer->isAnonymized()) {
            try {
                Mail::mailer('transactional')->to($customer->email)->queue(new PortalMessageNotificationMail($this->links->linkFor($customer, 7 * 24, $related)));
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return $message;
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    public function receiveFromCustomer(Customer $customer, string $body, ?Model $related = null, array $meta = [], string $event = 'form.submitted', ?string $title = null): Communication
    {
        $message = $this->store($customer, $body, CommunicationDirection::In, $related, null, $meta);

        $lead = $related instanceof Lead ? $related : (method_exists($related ?? new \stdClass, 'lead') ? $related->lead : null);
        $assignee = ($related && isset($related->assigned_to) ? User::query()->find($related->assigned_to) : null) ?: $lead?->assignee;

        $this->staff->notify(
            $event,
            $assignee,
            $title ?: __('portal.staff.new_message', ['customer' => '#'.$customer->getKey()]),
            PortalStaffNotifier::adminUrlFor($lead ?: $related) ?: PortalStaffNotifier::adminUrlFor($customer),
        );

        return $message;
    }

    /**
     * @return Collection<int, Communication>
     */
    public function thread(Customer $customer, int $limit = 200): Collection
    {
        return Communication::query()
            ->where('customer_id', $customer->getKey())
            ->where('channel', CommunicationChannel::Portal->value)
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->reverse()
            ->values();
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    protected function store(Customer $customer, string $body, CommunicationDirection $direction, ?Model $related, ?User $by, array $meta = []): Communication
    {
        return Communication::query()->create([
            'related_type' => $related?->getMorphClass(),
            'related_id' => $related?->getKey(),
            'customer_id' => $customer->getKey(),
            'channel' => CommunicationChannel::Portal,
            'direction' => $direction,
            'subject' => null,
            'body' => trim($body),
            'user_id' => $by?->getKey(),
            'meta' => $meta ?: null,
            'occurred_at' => now(),
        ]);
    }
}
