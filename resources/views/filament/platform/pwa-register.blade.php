{{-- Service worker registration + "Versiune nouă disponibilă – Actualizează" prompt (BODY_END hook). --}}
<script src="{{ asset('pwa/register.js') }}?v={{ config('platform.version') }}" defer nonce="{{ csp_nonce() }}"
        data-pg-sw="{{ url('/admin/sw.js') }}"
        data-message="{{ __('platform.pwa.update_available') }}"
        data-action="{{ __('platform.pwa.update_action') }}"></script>
