<?php

namespace App\Services\System;

use App\Models\AuditLog;
use Illuminate\Support\Str;

/**
 * Human readable rendering of audit entries (Romanian action / object labels, old → new diff rows, CSV safety).
 */
class AuditPresenter
{
    public static function actionLabel(string $action): string
    {
        $key = 'system.audit.actions.'.str_replace('.', '__', $action);
        $label = __($key);

        if ($label !== $key) {
            return (string) $label;
        }

        // Generic model events: "<model>.<created|updated|deleted|trashed|restored>".
        [$subject, $event] = array_pad(explode('.', $action, 2), 2, '');
        $eventKey = 'system.audit.events.'.$event;
        $eventLabel = __($eventKey);

        if ($event !== '' && $eventLabel !== $eventKey) {
            return self::typeLabel($subject).': '.$eventLabel;
        }

        return $action;
    }

    public static function actionColor(string $action): string
    {
        return match (true) {
            Str::endsWith($action, ['.deleted', '.trashed', 'failed', 'lockout', 'anonymized', 'deactivated', 'revoked']) => 'danger',
            Str::endsWith($action, ['.created', '.restored', 'activated', 'login']) => 'success',
            Str::startsWith($action, ['gdpr.', 'settings.', 'user.', 'role.', 'auth.']) => 'warning',
            default => 'gray',
        };
    }

    public static function typeLabel(?string $type): string
    {
        if (blank($type)) {
            return '–';
        }

        $key = 'system.audit.subjects.'.$type;
        $label = __($key);

        return $label === $key ? Str::headline((string) $type) : (string) $label;
    }

    public static function subjectLabel(?string $type, int|string|null $id): string
    {
        return blank($type) ? '–' : self::typeLabel($type).($id ? ' #'.$id : '');
    }

    /**
     * Rows for the old/new diff view.
     *
     * @return array<int, array{field: string, old: string, new: string, changed: bool}>
     */
    public static function diff(AuditLog $log): array
    {
        $old = self::flatten((array) $log->old_values);
        $new = self::flatten((array) $log->new_values);
        $rows = [];

        foreach (array_unique(array_merge(array_keys($old), array_keys($new))) as $field) {
            $before = $old[$field] ?? '';
            $after = $new[$field] ?? '';

            $rows[] = ['field' => (string) $field, 'old' => $before, 'new' => $after, 'changed' => $before !== $after];
        }

        return $rows;
    }

    /**
     * Flatten nested values to "a.b" => string.
     *
     * @param  array<string|int, mixed>  $values
     * @return array<string, string>
     */
    public static function flatten(array $values, string $prefix = ''): array
    {
        $flat = [];

        foreach ($values as $key => $value) {
            $path = $prefix === '' ? (string) $key : $prefix.'.'.$key;

            if (is_array($value)) {
                $flat += $value === [] ? [$path => '[]'] : self::flatten($value, $path);
            } else {
                $flat[$path] = match (true) {
                    $value === null => '',
                    is_bool($value) => $value ? 'da' : 'nu',
                    default => (string) $value,
                };
            }
        }

        return $flat;
    }

    /**
     * Neutralise spreadsheet formula injection (=, +, -, @, tab, CR at the start of a cell).
     */
    public static function csvSafe(mixed $value): string
    {
        $value = (string) ($value ?? '');

        return $value !== '' && preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value;
    }
}
