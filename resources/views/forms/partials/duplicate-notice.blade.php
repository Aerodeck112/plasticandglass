<strong class="pg-alert__title">{{ __('forms.duplicate.title') }}</strong>
<p>
    {{ __('forms.duplicate.body') }}
    @if (filled(settings('company.phone')))
        {!! __('forms.duplicate.call', ['phone' => '<a href="tel:'.e(preg_replace('/[^0-9+]/', '', (string) settings('company.phone'))).'">'.e(settings('company.phone')).'</a>']) !!}
    @endif
</p>
@if (Route::has('portal.login'))
    <p>{{ __('forms.duplicate.portal') }} <a href="{{ route('portal.login') }}">{{ __('forms.duplicate.portal_link') }}</a>.</p>
@endif
