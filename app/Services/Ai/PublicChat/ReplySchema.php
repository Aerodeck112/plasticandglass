<?php

namespace App\Services\Ai\PublicChat;

/**
 * The only thing the public model can produce: {reply, suggested_action, form_key}.
 *
 * The model has no tools. Whatever it returns is validated here against server-side allow-lists; anything else
 * becomes a safe fallback, so injected instructions cannot widen what the assistant is able to do.
 */
class ReplySchema
{
    public const ACTIONS = ['none', 'show_form', 'offer_handoff', 'collect_contact'];

    public const MAX_REPLY_CHARS = 2000;

    /**
     * @param  array<int, string>  $formKeys
     * @return array<string, mixed>
     */
    public static function jsonSchema(array $formKeys): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'reply' => ['type' => 'string'],
                'suggested_action' => ['type' => 'string', 'enum' => self::ACTIONS],
                'form_key' => ['anyOf' => [
                    ['type' => 'string', 'enum' => array_values($formKeys) ?: ['contact']],
                    ['type' => 'null'],
                ]],
            ],
            'required' => ['reply', 'suggested_action', 'form_key'],
            'additionalProperties' => false,
        ];
    }

    /**
     * Validate raw model output. Returns null when it is unusable (caller falls back).
     *
     * @param  array<int, string>  $formKeys  allowed form keys
     * @return array{reply: string, action: string, form_key: ?string}|null
     */
    public static function parse(?string $raw, array $formKeys): ?array
    {
        $raw = trim((string) $raw);

        if ($raw === '') {
            return null;
        }

        // Tolerate a fenced block around the JSON object.
        if (preg_match('/^```(?:json)?\s*(.+?)\s*```$/s', $raw, $match)) {
            $raw = $match[1];
        }

        $data = json_decode($raw, true);

        if (! is_array($data) || ! is_string($data['reply'] ?? null)) {
            return null;
        }

        $reply = trim($data['reply']);

        if ($reply === '') {
            return null;
        }

        $action = is_string($data['suggested_action'] ?? null) && in_array($data['suggested_action'], self::ACTIONS, true)
            ? $data['suggested_action']
            : 'none';

        $formKey = is_string($data['form_key'] ?? null) && in_array($data['form_key'], $formKeys, true)
            ? $data['form_key']
            : null;

        if ($action === 'show_form' && $formKey === null) {
            $action = 'none';
        }

        if ($action !== 'show_form') {
            $formKey = null;
        }

        return [
            'reply' => mb_substr($reply, 0, self::MAX_REPLY_CHARS),
            'action' => $action,
            'form_key' => $formKey,
        ];
    }
}
