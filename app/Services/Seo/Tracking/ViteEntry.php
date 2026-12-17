<?php

namespace App\Services\Seo\Tracking;

use Illuminate\Foundation\Vite;
use Throwable;

/**
 * Vite tags for the module's own entries that never break a page: when the build manifest does not contain the
 * entry yet (assets not rebuilt) nothing is printed and the problem is reported once per request.
 */
final class ViteEntry
{
    /**
     * @param  array<int, string>  $entries
     */
    public static function tags(array $entries): string
    {
        $html = '';

        foreach ($entries as $entry) {
            try {
                $html .= app(Vite::class)([$entry])->toHtml();
            } catch (Throwable $exception) {
                if (! app()->runningUnitTests()) {
                    report($exception);
                }
            }
        }

        return $html;
    }
}
