<?php

namespace App\Support\Concerns;

use App\Models\AuditLog;
use App\Support\Audit;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Logs created / updated / deleted / restored events into `audit_logs`.
 *
 * Actions are named "<snake_model>.<event>", e.g. "lead.updated".
 * Never logged: hidden attributes, password / token / secret-like attributes (see Audit::isSensitive()),
 * anything listed in an optional `protected array $auditExclude = [...]` on the model, and timestamps on update.
 * Call `Model::withoutAuditing(fn () => …)` to silence logging for bulk/system operations.
 */
trait Auditable
{
    public static function bootAuditable(): void
    {
        static::created(function (self $model): void {
            $model->writeAudit('created', null, $model->auditableValues($model->getAttributes()));
        });

        static::updated(function (self $model): void {
            $changes = $model->getChanges();
            unset($changes[$model->getUpdatedAtColumn()], $changes[$model->getCreatedAtColumn()]);

            $new = $model->auditableValues($changes);

            if ($new === []) {
                return;
            }

            $old = array_intersect_key($model->getRawOriginalForAudit(), $new);

            $model->writeAudit('updated', $old, $new);
        });

        static::deleted(function (self $model): void {
            $forced = ! method_exists($model, 'isForceDeleting') || $model->isForceDeleting();

            $model->writeAudit($forced ? 'deleted' : 'trashed', $model->auditableValues($model->getAttributes()), null);
        });

        if (method_exists(static::class, 'restored')) {
            static::restored(function (self $model): void {
                $model->writeAudit('restored', null, null);
            });
        }
    }

    /**
     * Run a callback without writing audit entries (all Auditable models).
     */
    public static function withoutAuditing(callable $callback): mixed
    {
        $previous = Audit::$disabled;
        Audit::$disabled = true;

        try {
            return $callback();
        } finally {
            Audit::$disabled = $previous;
        }
    }

    /**
     * @return MorphMany<AuditLog, $this>
     */
    public function auditLogs(): MorphMany
    {
        return $this->morphMany(AuditLog::class, 'subject')->latest('id');
    }

    public function auditAction(string $event): string
    {
        return str(class_basename($this))->snake().'.'.$event;
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    protected function auditableValues(array $values): array
    {
        $excluded = array_merge($this->getHidden(), property_exists($this, 'auditExclude') ? $this->auditExclude : []);

        return Audit::sanitize($values, $excluded);
    }

    /**
     * @return array<string, mixed>
     */
    protected function getRawOriginalForAudit(): array
    {
        // In the `updated` event the originals are not synced yet, so this is the pre-update state.
        return $this->getRawOriginal();
    }

    /**
     * @param  array<string, mixed>|null  $old
     * @param  array<string, mixed>|null  $new
     */
    protected function writeAudit(string $event, ?array $old, ?array $new): void
    {
        if (Audit::$disabled) {
            return;
        }

        Audit::log($this->auditAction($event), $this, [], $old, $new);
    }
}
