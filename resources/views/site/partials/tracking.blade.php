{{--
    Tag loader + event tracking (SEO & Consent module). No inline JavaScript: configuration travels in the
    #pg-config JSON island, behaviour is in resources/js/entries/tracking.js.
    Nothing from Google / Meta is requested before the matching consent (see docs/internal/TRACKING_PLAN.md).
--}}
@include('site.partials.pg-config')
{!! \App\Services\Seo\Tracking\ViteEntry::tags(['resources/js/entries/tracking.js']) !!}
