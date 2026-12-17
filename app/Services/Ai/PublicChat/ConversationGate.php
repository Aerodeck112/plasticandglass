<?php

namespace App\Services\Ai\PublicChat;

use App\Enums\AiChannel;
use App\Enums\AiConversationStatus;
use App\Models\AiConversation;
use App\Support\Tokens;
use Illuminate\Support\Str;

/**
 * Creates public conversations and resolves them by uuid + secret session token.
 *
 * The plain token is returned to the browser exactly once; only its sha256 hash is stored. A uuid alone never
 * gives access (no IDOR), and a wrong token is indistinguishable from an unknown conversation.
 */
class ConversationGate
{
    public const CHALLENGE_MIN_AGE = 2;        // seconds between rendering the widget and starting a chat (time-trap)

    public const CHALLENGE_MAX_AGE = 43200;    // 12 h

    /**
     * @return array{0: AiConversation, 1: string} conversation + plain token
     */
    public function start(?string $ip): array
    {
        $token = Tokens::generate();

        $conversation = AiConversation::query()->create([
            'channel' => AiChannel::Public,
            'status' => AiConversationStatus::Open,
            'session_hash' => Tokens::hash($token),
            // Only a keyed fingerprint of the IP is kept (abuse control); never the address itself.
            'meta' => ['ip_fingerprint' => Tokens::fingerprint($ip)],
        ]);

        return [$conversation, $token];
    }

    public function find(?string $uuid, ?string $token): ?AiConversation
    {
        if (! is_string($uuid) || ! Str::isUuid($uuid) || ! is_string($token) || $token === '' || strlen($token) > 128) {
            return null;
        }

        $conversation = AiConversation::query()
            ->where('uuid', $uuid)
            ->where('channel', AiChannel::Public->value)
            ->first();

        if ($conversation === null || ! Tokens::verify($token, $conversation->session_hash)) {
            return null;
        }

        return $conversation;
    }

    /**
     * Signed timestamp embedded in the widget markup; start() requests must present it (time-trap against bots).
     */
    public function issueChallenge(): string
    {
        $time = (string) now()->getTimestamp();

        return $time.'.'.$this->sign($time);
    }

    /**
     * "ok" | "too_fast" | "invalid" (expired or forged).
     */
    public function checkChallenge(?string $challenge): string
    {
        if (! is_string($challenge) || ! preg_match('/^(\d{9,11})\.([a-f0-9]{64})$/', $challenge, $match)) {
            return 'invalid';
        }

        if (! hash_equals($this->sign($match[1]), $match[2])) {
            return 'invalid';
        }

        $age = now()->getTimestamp() - (int) $match[1];

        if ($age > self::CHALLENGE_MAX_AGE || $age < 0) {
            return 'invalid';
        }

        return $age < self::CHALLENGE_MIN_AGE ? 'too_fast' : 'ok';
    }

    protected function sign(string $time): string
    {
        return hash_hmac('sha256', 'ai-chat-challenge|'.$time, (string) config('app.key'));
    }
}
