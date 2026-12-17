<?php

namespace App\Services\Ai\PublicChat;

use Illuminate\Support\Facades\Vite;
use Illuminate\Support\HtmlString;
use Throwable;

/**
 * Data for the `ai.widget` Blade partial: whether to render it, the JSON config for the script and the asset tags.
 * Nothing secret is exposed: no API key, no model name, no prompt.
 */
class WidgetConfig
{
    public const ENTRIES = ['resources/css/ai-widget.css', 'resources/js/ai-widget.js'];

    public function __construct(protected ConversationGate $gate) {}

    public function enabled(): bool
    {
        return filter_var(settings('ai.widget_enabled', true), FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * @return array<string, mixed>
     */
    public function config(): array
    {
        return [
            'base' => url('/chat-asistent'),
            'csrf' => csrf_token(),
            'challenge' => $this->gate->issueChallenge(),
            'privacyUrl' => (new FormLinks)->safeUrl(settings('ai.privacy_url')),
            'i18n' => (array) trans('ai.widget'),
        ];
    }

    /**
     * Vite tags for the two widget entries, or an empty string when they are not built (never throws).
     */
    public function assets(): HtmlString
    {
        try {
            if (app()->runningUnitTests()) {
                return new HtmlString('');
            }

            if (! Vite::isRunningHot()) {
                $manifest = public_path('build/manifest.json');
                $entries = is_file($manifest) ? json_decode((string) file_get_contents($manifest), true) : null;

                foreach (self::ENTRIES as $entry) {
                    if (! is_array($entries) || ! isset($entries[$entry])) {
                        return new HtmlString('');
                    }
                }
            }

            return new HtmlString((string) Vite::withEntryPoints(self::ENTRIES)->toHtml());
        } catch (Throwable $e) {
            report($e);

            return new HtmlString('');
        }
    }
}
