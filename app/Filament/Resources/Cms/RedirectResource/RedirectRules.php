<?php

namespace App\Filament\Resources\Cms\RedirectResource;

use App\Models\Redirect;

/**
 * Validation of a redirect (used by the admin form and by the CSV import).
 *
 * - `from_path` is a path on this site ("/vechea-pagina"): no scheme, no host, not "/" and not an admin/system path.
 * - `to_url` is a site-relative path ("/noua-pagina") or an absolute http(s) URL. `javascript:`, `data:` and other
 *   schemes, protocol-relative URLs ("//host"), backslashes and control characters are refused (open redirect / XSS).
 * - No loops: a redirect may not point to itself, nor close a chain of existing redirects back to its own source.
 */
class RedirectRules
{
    public const STATUS_CODES = [301 => '301 – permanent', 302 => '302 – temporar'];

    public const RESERVED_PREFIXES = ['admin', 'install', 'api', 'livewire', 'filament', 'storage', 'build', 'up'];

    /**
     * @return string|null Romanian error message, or null when the source path is acceptable
     */
    public static function validateFrom(?string $from): ?string
    {
        $from = trim((string) $from);

        if ($from === '') {
            return __('cms.redirects.errors.from_required');
        }

        if (! str_starts_with($from, '/') || str_starts_with($from, '//') || preg_match('/[\x00-\x20\x7F\\\\]/', $from) || preg_match('#^[a-z][a-z0-9+.\-]*:#i', $from)) {
            return __('cms.redirects.errors.from_relative');
        }

        if (strlen($from) > 255) {
            return __('cms.redirects.errors.too_long');
        }

        $normalized = Redirect::normalizePath($from);

        if ($normalized === '/') {
            return __('cms.redirects.errors.from_home');
        }

        $first = strtolower(explode('/', ltrim($normalized, '/'))[0]);

        if (in_array($first, self::RESERVED_PREFIXES, true)) {
            return __('cms.redirects.errors.from_reserved');
        }

        return null;
    }

    /**
     * @return string|null Romanian error message, or null when the target is acceptable
     */
    public static function validateTo(?string $to): ?string
    {
        $to = trim((string) $to);

        if ($to === '') {
            return __('cms.redirects.errors.to_required');
        }

        if (strlen($to) > 500) {
            return __('cms.redirects.errors.too_long');
        }

        if (preg_match('/[\x00-\x20\x7F\\\\]/', $to)) {
            return __('cms.redirects.errors.to_invalid');
        }

        if (str_starts_with($to, '/')) {
            return str_starts_with($to, '//') ? __('cms.redirects.errors.to_invalid') : null;
        }

        if (! preg_match('#^https?://#i', $to)) {
            return __('cms.redirects.errors.to_invalid');
        }

        $parts = parse_url($to);

        if (! is_array($parts) || blank($parts['host'] ?? null) || isset($parts['user']) || isset($parts['pass'])) {
            return __('cms.redirects.errors.to_invalid');
        }

        return null;
    }

    /**
     * Loop detection against the stored (active or not) redirects plus the optional in-memory map of an import.
     *
     * @param  array<string, string>  $pending  normalised from_path => to_url of rows being imported together
     */
    public static function createsLoop(string $from, string $to, ?int $ignoreId = null, array $pending = []): bool
    {
        $source = Redirect::normalizePath($from);
        $current = self::localPath($to);
        $seen = [];

        while ($current !== null) {
            if ($current === $source) {
                return true;
            }

            if (isset($seen[$current])) {
                return false; // an existing loop that does not involve this redirect
            }

            $seen[$current] = true;

            $next = $pending[$current] ?? Redirect::query()
                ->where('from_path', $current)
                ->when($ignoreId !== null, fn ($query) => $query->whereKeyNot($ignoreId))
                ->value('to_url');

            $current = $next === null ? null : self::localPath((string) $next);
        }

        return false;
    }

    /**
     * Normalised path when the target is on this site (relative, or absolute on the app / company host), else null.
     */
    public static function localPath(string $to): ?string
    {
        $to = trim($to);

        if (str_starts_with($to, '/')) {
            return Redirect::normalizePath($to);
        }

        $host = strtolower((string) parse_url($to, PHP_URL_HOST));

        if ($host === '') {
            return null;
        }

        $own = array_filter(array_map(
            fn ($url): string => preg_replace('/^www\./', '', strtolower((string) parse_url((string) $url, PHP_URL_HOST))) ?? '',
            [config('app.url'), settings('company.website')],
        ));

        return in_array(preg_replace('/^www\./', '', $host), $own, true) ? Redirect::normalizePath($to) : null;
    }

    /**
     * All checks for one redirect.
     *
     * @param  array<string, string>  $pending
     */
    public static function validate(?string $from, ?string $to, ?int $ignoreId = null, array $pending = []): ?string
    {
        return self::validateFrom($from)
            ?? self::validateTo($to)
            ?? (self::createsLoop((string) $from, (string) $to, $ignoreId, $pending) ? __('cms.redirects.errors.loop') : null);
    }
}
