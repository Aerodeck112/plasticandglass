<?php

use App\Models\AuditLog;
use App\Support\Audit;
use App\Support\Settings;
use Illuminate\Database\Eloquent\Model;

if (! function_exists('settings')) {
    /**
     * Read a runtime setting: settings('company.phone'), settings('mail.smtp_password').
     * Without arguments returns the App\Support\Settings service.
     * Blank stored values (null / '') return $default. Never throws when the table is missing.
     *
     * @return ($key is null ? Settings : mixed)
     */
    function settings(?string $key = null, mixed $default = null): mixed
    {
        $settings = app(Settings::class);

        return $key === null ? $settings : $settings->get($key, $default);
    }
}

if (! function_exists('audit')) {
    /**
     * Record a manual audit entry: audit('quote.sent', $quote, ['to' => $email]).
     * Returns null (and reports the error) if the entry could not be written.
     *
     * @param  array<string, mixed>  $meta
     */
    function audit(string $action, ?Model $subject = null, array $meta = []): ?AuditLog
    {
        return Audit::log($action, $subject, $meta);
    }
}
