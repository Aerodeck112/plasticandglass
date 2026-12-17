{{--
    Public chat widget (AI team). Include once per page, before </body>:  @include('ai.widget')
    Renders only a small fixed launcher; the panel is built by resources/js/ai-widget.js on first interaction.
    Theme with CSS custom properties on .pg-ai (see resources/css/ai-widget.css): --pg-accent, --pg-accent-contrast,
    --pg-surface, --pg-text, --pg-muted, --pg-border, --pg-radius, --pg-font, --pg-z.
--}}
@php($pgAiWidget = app(\App\Services\Ai\PublicChat\WidgetConfig::class))
@if ($pgAiWidget->enabled())
    <div id="pg-ai-widget" class="pg-ai" data-config="{{ json_encode($pgAiWidget->config(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}">
        <button type="button" class="pg-ai__launcher" aria-haspopup="dialog" aria-expanded="false" aria-controls="pg-ai-panel">
            <svg class="pg-ai__launcher-icon" viewBox="0 0 24 24" width="24" height="24" aria-hidden="true" focusable="false">
                <path fill="currentColor" d="M4 4h16a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2h-7l-5 4v-4H4a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2zm3 5v2h10V9H7zm0 3.5v2h7v-2H7z"/>
            </svg>
            <span class="pg-ai__sr">{{ __('ai.widget.launcher') }}</span>
        </button>
    </div>
    {{ $pgAiWidget->assets() }}
@endif
