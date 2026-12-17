<?php

namespace App\Services\Forms\Security;

use Illuminate\Support\Facades\Cache;

/**
 * Stateless signed tokens printed in every form:
 *  - time-trap token: when the form was rendered (a submit that arrives sooner than a human could fill it is spam);
 *  - idempotency token: one random id per rendered form, remembered after the first successful submit so that a
 *    double click, a refresh or the back button can never create a second lead.
 */
class FormTokens
{
    public const MAX_AGE_HOURS = 24;

    public function issue(string $form): string
    {
        $payload = now()->getTimestamp().'.'.bin2hex(random_bytes(12));

        return $payload.'.'.$this->sign($form, $payload);
    }

    /**
     * @return array{valid: bool, age: ?int, id: ?string}
     */
    public function read(string $form, mixed $token): array
    {
        if (! is_string($token) || ! preg_match('/^(\d{10})\.([a-f0-9]{24})\.([a-f0-9]{64})$/', $token, $m)
            || ! hash_equals($this->sign($form, $m[1].'.'.$m[2]), $m[3])) {
            return ['valid' => false, 'age' => null, 'id' => null];
        }

        $age = now()->getTimestamp() - (int) $m[1];

        return ['valid' => $age >= 0 && $age <= self::MAX_AGE_HOURS * 3600, 'age' => $age, 'id' => hash('sha256', $form.'|'.$m[2])];
    }

    protected function sign(string $form, string $payload): string
    {
        return hash_hmac('sha256', 'forms-token|'.$form.'|'.$payload, (string) config('app.key'));
    }

    /** Atomically claims the idempotency id. Returns false when the same form instance was already submitted. */
    public function claim(string $id): bool
    {
        return Cache::add('forms:idem:'.$id, 'pending', now()->addHours(self::MAX_AGE_HOURS));
    }

    public function complete(string $id, string $reference): void
    {
        Cache::put('forms:idem:'.$id, $reference, now()->addHours(self::MAX_AGE_HOURS));
    }

    public function release(string $id): void
    {
        Cache::forget('forms:idem:'.$id);
    }

    /** Reference stored by the first submit, or null while it is pending / unknown. */
    public function result(string $id): ?string
    {
        $value = Cache::get('forms:idem:'.$id);

        return is_string($value) && $value !== 'pending' ? $value : null;
    }
}
