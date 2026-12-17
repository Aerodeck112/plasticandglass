<?php

namespace App\Services\Ai\PublicChat;

use App\Enums\AiMessageRole;
use App\Enums\CommunicationChannel;
use App\Enums\CommunicationDirection;
use App\Enums\ConsentType;
use App\Enums\LeadType;
use App\Models\AiConversation;
use App\Models\Communication;
use App\Models\ConsentLog;
use App\Models\Customer;
use App\Models\Lead;
use App\Support\Tokens;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Turns a chat into a CRM lead. Called only from the explicit "send my details" endpoint with validated,
 * visitor-typed fields and an accepted processing notice – never from model output.
 */
class LeadCapture
{
    public const SOURCE = 'ai_chat';

    /**
     * @param  array{name: string, email?: ?string, phone?: ?string, message?: ?string, type?: ?string}  $data
     */
    public function create(AiConversation $conversation, array $data, ?string $ip = null, ?string $userAgent = null): Lead
    {
        if ($conversation->lead_id !== null && $conversation->lead) {
            return $conversation->lead; // one lead per conversation (idempotent re-submit)
        }

        $type = ($data['type'] ?? null) === 'quote' ? LeadType::Quote : LeadType::Contact;
        $email = isset($data['email']) && $data['email'] !== '' ? mb_strtolower(trim((string) $data['email'])) : null;
        $phone = isset($data['phone']) && $data['phone'] !== '' ? trim((string) $data['phone']) : null;
        $name = trim((string) $data['name']);
        $message = trim((string) ($data['message'] ?? ''));

        $lead = DB::transaction(function () use ($conversation, $type, $email, $phone, $name, $message): Lead {
            $customer = Customer::findByContact($email, $phone);

            $lead = Lead::query()->create([
                'type' => $type,
                'title' => __('ai.lead.title', ['name' => $name]),
                'description' => $message !== '' ? $message : $this->firstVisitorMessages($conversation),
                'source' => self::SOURCE,
                'source_detail' => 'conversation:'.$conversation->uuid,
                'customer_id' => $customer?->getKey(),
                'contact_name' => $name,
                'contact_email' => $email,
                'contact_phone' => $phone,
            ]);

            Communication::query()->create([
                'related_type' => $lead->getMorphClass(),
                'related_id' => $lead->getKey(),
                'customer_id' => $customer?->getKey(),
                'channel' => CommunicationChannel::Chat,
                'direction' => CommunicationDirection::In,
                'subject' => __('ai.lead.transcript_subject'),
                'body' => $this->transcript($conversation),
                'occurred_at' => now(),
                'meta' => ['conversation_uuid' => $conversation->uuid, 'source' => self::SOURCE],
            ]);

            $conversation->update([
                'lead_id' => $lead->getKey(),
                'visitor_name' => $name,
                'visitor_email' => $email,
                'visitor_phone' => $phone,
            ]);

            return $lead;
        });

        $this->recordConsent($lead, $email, $ip, $userAgent);

        if (class_exists(\App\Events\LeadCreated::class)) {
            try {
                event(new \App\Events\LeadCreated($lead));
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $lead;
    }

    /**
     * Plain-text transcript ("Vizitator: … / Asistent: … / Operator: …").
     */
    public function transcript(AiConversation $conversation): string
    {
        $lines = [];

        foreach ($conversation->messages()->get() as $message) {
            $who = match (true) {
                $message->role === AiMessageRole::User => __('ai.roles.visitor'),
                (bool) ($message->meta['operator'] ?? false) => __('ai.roles.operator'),
                $message->role === AiMessageRole::Assistant => __('ai.roles.assistant'),
                default => null,
            };

            if ($who === null) {
                continue;
            }

            $lines[] = '['.$message->created_at?->timezone('Europe/Bucharest')->format('d.m.Y H:i').'] '.$who.': '.$message->content;
        }

        return implode("\n", $lines);
    }

    protected function firstVisitorMessages(AiConversation $conversation): ?string
    {
        $text = $conversation->messages()
            ->where('role', AiMessageRole::User->value)
            ->limit(3)
            ->pluck('content')
            ->implode("\n");

        return $text !== '' ? mb_substr($text, 0, 2000) : null;
    }

    protected function recordConsent(Lead $lead, ?string $email, ?string $ip, ?string $userAgent): void
    {
        try {
            // Platform team's recorder, when present; otherwise write the proof directly.
            if (class_exists(\App\Services\Gdpr\ConsentRecorder::class) && $this->recordViaRecorder($lead, $email, $ip, $userAgent)) {
                return;
            }

            ConsentLog::query()->create([
                'subject_type' => $lead->getMorphClass(),
                'subject_id' => $lead->getKey(),
                'email' => $email,
                'type' => ConsentType::ProcessingNotice,
                'granted' => true,
                'policy_version' => (string) settings('gdpr.policy_version', '1.0'),
                'ip_hash' => Tokens::fingerprint($ip),
                'user_agent' => $userAgent !== null ? mb_substr($userAgent, 0, 255) : null,
                'source' => self::SOURCE,
            ]);
        } catch (Throwable $e) {
            report($e);
        }
    }

    protected function recordViaRecorder(Lead $lead, ?string $email, ?string $ip, ?string $userAgent): bool
    {
        return false;
    }
}
