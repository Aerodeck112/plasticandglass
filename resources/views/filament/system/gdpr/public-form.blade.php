{{--
    Public GDPR request form – framework / style agnostic partial (plain semantic HTML, no CSS classes required).
    Include it anywhere in the public site:   @include('filament.system.gdpr.public-form')
    It posts to route('gdpr.request.store'); validation errors come back in the "gdpr" error bag and the
    success flag in session('gdpr_status') === 'sent'. Class names (gdpr-form__*) are hooks only.
--}}
@php
    $gdprErrors = ($errors ?? null)?->getBag('gdpr') ?? new \Illuminate\Support\MessageBag;
    $gdprStatus = $status ?? session('gdpr_status');
    $gdprTypes = \App\Enums\GdprRequestType::options();
    $gdprContact = settings('gdpr.dpo_email') ?: settings('company.email');
@endphp
<section id="gdpr-cerere" class="gdpr-form" aria-labelledby="gdpr-cerere-titlu">
    @php $gdprHeading = in_array($headingTag ?? 'h2', ['h1', 'h2', 'h3'], true) ? $headingTag : 'h2'; @endphp
    <{{ $gdprHeading }} id="gdpr-cerere-titlu" class="gdpr-form__title">{{ __('system.gdpr.public.title') }}</{{ $gdprHeading }}>

    @if ($gdprStatus === 'sent')
        <p class="gdpr-form__success" role="status">{{ __('system.gdpr.public.sent') }}</p>
    @else
        <p class="gdpr-form__intro">{{ __('system.gdpr.public.intro') }}</p>

        @if ($gdprErrors->any())
            <div class="gdpr-form__errors" role="alert">
                <p>{{ __('system.gdpr.public.invalid') }}</p>
                <ul>
                    @foreach ($gdprErrors->all() as $message)
                        <li>{{ $message }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form method="POST" action="{{ route('gdpr.request.store') }}" class="gdpr-form__form" novalidate>
            @csrf

            <p class="gdpr-form__field">
                <label for="gdpr-type">{{ __('system.gdpr.public.fields.type') }}</label>
                <select id="gdpr-type" name="type" required @if ($gdprErrors->has('type')) aria-invalid="true" @endif>
                    @foreach ($gdprTypes as $value => $label)
                        <option value="{{ $value }}" @selected(old('type') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </p>

            <p class="gdpr-form__field">
                <label for="gdpr-name">{{ __('system.gdpr.public.fields.name') }}</label>
                <input id="gdpr-name" type="text" name="name" value="{{ old('name') }}" required maxlength="255" autocomplete="name" @if ($gdprErrors->has('name')) aria-invalid="true" @endif>
            </p>

            <p class="gdpr-form__field">
                <label for="gdpr-email">{{ __('system.gdpr.public.fields.email') }}</label>
                <input id="gdpr-email" type="email" name="email" value="{{ old('email') }}" required maxlength="255" autocomplete="email" aria-describedby="gdpr-email-help" @if ($gdprErrors->has('email')) aria-invalid="true" @endif>
                <small id="gdpr-email-help">{{ __('system.gdpr.public.email_help') }}</small>
            </p>

            <p class="gdpr-form__field">
                <label for="gdpr-details">{{ __('system.gdpr.public.fields.details') }}</label>
                <textarea id="gdpr-details" name="details" rows="5" maxlength="5000">{{ old('details') }}</textarea>
            </p>

            {{-- Honeypot: hidden from people and assistive technology; bots that fill it are ignored. --}}
            <div style="position:absolute;left:-10000px;top:auto;width:1px;height:1px;overflow:hidden;" aria-hidden="true">
                <label for="gdpr-website">Website</label>
                <input id="gdpr-website" type="text" name="{{ \App\Http\Controllers\Gdpr\GdprRequestController::HONEYPOT }}" value="" tabindex="-1" autocomplete="off">
            </div>

            <p class="gdpr-form__field gdpr-form__field--checkbox">
                <label for="gdpr-confirm">
                    <input id="gdpr-confirm" type="checkbox" name="confirm" value="1" required @checked(old('confirm')) @if ($gdprErrors->has('confirm')) aria-invalid="true" @endif>
                    {{ __('system.gdpr.public.confirm_label') }}
                </label>
            </p>

            <p class="gdpr-form__actions">
                <button type="submit">{{ __('system.gdpr.public.submit') }}</button>
            </p>
        </form>

        @if (filled($gdprContact))
            <p class="gdpr-form__contact">{{ __('system.gdpr.public.contact', ['email' => $gdprContact]) }}</p>
        @endif
    @endif
</section>
