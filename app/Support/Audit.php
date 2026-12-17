<?php

namespace App\Support;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Throwable;

/**
 * Writes rows into `audit_logs`. Used by the Auditable trait and the audit() helper.
 * Sensitive attributes are always stripped before anything is persisted.
 */
class Audit
{
    /** When true, the Auditable trait writes nothing (see Auditable::withoutAuditing()). Manual audit() calls still log. */
    public static bool $disabled = false;

    /** Attribute names that are never logged (exact match). */
    public const SENSITIVE_KEYS = [
        'password',
        'remember_token',
        'app_authentication_secret',
        'app_authentication_recovery_codes',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'api_key',
    ];

    /** Attribute name fragments that are never logged. */
    public const SENSITIVE_FRAGMENTS = ['password', 'secret', 'token', 'recovery_code', 'api_key'];

    /**
     * @param  array<string, mixed>  $meta
     * @param  array<string, mixed>|null  $old
     * @param  array<string, mixed>|null  $new
     */
    public static function log(string $action, ?Model $subject = null, array $meta = [], ?array $old = null, ?array $new = null): ?AuditLog
    {
        try {
            $request = app()->runningInConsole() && ! app()->runningUnitTests() ? null : request();

            return AuditLog::query()->create([
                'user_id' => Auth::id(),
                'action' => $action,
                'subject_type' => $subject?->getMorphClass(),
                'subject_id' => $subject?->getKey(),
                'old_values' => $old === null ? null : self::sanitize($old),
                'new_values' => $new === null ? null : self::sanitize($new),
                'meta' => $meta === [] ? null : self::sanitize($meta),
                'ip' => $request?->ip(),
                'user_agent' => $request ? Str::limit((string) $request->userAgent(), 497, '...') : null,
            ]);
        } catch (Throwable $e) {
            // Auditing must never break the business operation; surface the problem in the log instead.
            report($e);

            return null;
        }
    }

    /**
     * Remove sensitive keys (recursively) from an attribute array.
     *
     * @param  array<string|int, mixed>  $values
     * @param  array<int, string>  $extraExcluded
     * @return array<string|int, mixed>
     */
    public static function sanitize(array $values, array $extraExcluded = []): array
    {
        $clean = [];

        foreach ($values as $key => $value) {
            if (is_string($key) && (in_array($key, $extraExcluded, true) || self::isSensitive($key))) {
                continue;
            }

            $clean[$key] = is_array($value) ? self::sanitize($value) : $value;
        }

        return $clean;
    }

    public static function isSensitive(string $key): bool
    {
        $key = strtolower($key);

        if (in_array($key, self::SENSITIVE_KEYS, true)) {
            return true;
        }

        foreach (self::SENSITIVE_FRAGMENTS as $fragment) {
            if (str_contains($key, $fragment)) {
                return true;
            }
        }

        return false;
    }
}
