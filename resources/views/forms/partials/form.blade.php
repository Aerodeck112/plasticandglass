{{--
    Generic schema-driven form. Usage (any page):
        @include('forms.partials.form', ['form' => 'cerere-oferta'])
    Optional: 'service' => service slug (context / preselection), 'heading' => false, 'compact' => true, 'id' => 'custom-id'.
    Works without JavaScript (all steps stacked, plain file inputs); resources/js/entries/forms.js enhances it.
--}}
@php
    $f = app(\App\Services\Forms\FormPresenter::class)->present($form, [
        'service' => ($service ?? null) instanceof \Illuminate\Database\Eloquent\Model ? $service->slug : ($service ?? null),
        'heading' => $heading ?? true,
        'compact' => $compact ?? null,
        'id' => $id ?? null,
    ]);
@endphp
@if ($f)
    @php
        $schema = $f['schema'];
        $steps = $schema->steps();
        $multi = count($steps) > 1;
        $errors_ = $f['errors'];
        $fid = $f['id'];
    @endphp
    @once
        @vite(['resources/css/entries/forms.css', 'resources/js/entries/forms.js'])
    @endonce
    <div @class(['pg-form-card', 'pg-form-card--compact' => $f['compact']]) id="{{ $fid }}">
        @if ($f['heading'])
            <header class="pg-form-card__head">
                <h2 class="pg-h3 pg-form-card__title">{{ $schema->name }}</h2>
                @if ($schema->description)
                    <p class="pg-form-card__lead">{{ $schema->description }}</p>
                @endif
            </header>
        @endif

        <form class="pg-form" method="post" action="{{ $f['action'] }}" enctype="multipart/form-data" accept-charset="UTF-8"
            data-pg-form="{{ $f['key'] }}" data-pg-attribution data-steps="{{ count($steps) }}"
            @if ($f['firstInvalidStep'] !== null) data-start-step="{{ $f['firstInvalidStep'] }}" @endif
            @if ($errors_->any()) data-has-errors @endif>
            @csrf
            <input type="hidden" name="{{ $f['tokenField'] }}" value="{{ $f['timeToken'] }}">
            @if ($f['draftToken'])
                <input type="hidden" name="draft" value="{{ $f['draftToken'] }}">
            @endif
            @if ($f['service'])
                <input type="hidden" name="_service" value="{{ $f['service'] }}">
            @endif
            <div class="pg-form__hp" aria-hidden="true">
                <label for="{{ $fid }}-hp">Website</label>
                <input type="text" id="{{ $fid }}-hp" name="{{ $f['honeypot'] }}" value="" tabindex="-1" autocomplete="off">
            </div>

            <div class="pg-alert pg-alert--danger pg-form__summary" role="alert" tabindex="-1" data-pg-summary @if (! $errors_->any()) hidden @endif>
                <strong class="pg-alert__title">{{ __('forms.validation.summary_title') }}</strong>
                <ul data-pg-summary-list>
                    @foreach ($errors_->getMessages() as $name => $messages)
                        <li>
                            @if ($schema->field($name))
                                <a href="#{{ $fid }}-{{ $name }}">{{ $messages[0] }}</a>
                            @else
                                {{ $messages[0] }}
                            @endif
                        </li>
                    @endforeach
                </ul>
            </div>

            @if (($f['notice']['type'] ?? null) === 'duplicate_plate')
                <div class="pg-alert pg-alert--warning pg-form__notice" data-pg-duplicate-notice>
                    @include('forms.partials.duplicate-notice')
                </div>
            @elseif ($f['config']['plateCheckUrl'])
                <template data-pg-duplicate-template>
                    <div class="pg-alert pg-alert--warning pg-form__notice" data-pg-duplicate-notice role="status">
                        @include('forms.partials.duplicate-notice')
                    </div>
                </template>
            @endif

            @if ($multi)
                <ol class="pg-steps pg-form__progress" data-pg-progress aria-label="{{ __('forms.progress_label') }}" hidden>
                    @foreach ($steps as $i => $step)
                        <li data-pg-progress-item="{{ $i }}">{{ $step['title'] }}</li>
                    @endforeach
                </ol>
                <p class="pg-form__step-count" data-pg-step-count aria-live="polite" hidden></p>
            @endif

            <p class="pg-hint pg-form__legend">{{ __('forms.required_legend') }}</p>

            @foreach ($steps as $i => $step)
                <fieldset class="pg-form__step" data-pg-step="{{ $i }}" @if ($multi) aria-labelledby="{{ $fid }}-step-{{ $i }}" @endif>
                    @if ($multi)
                        <legend class="pg-form__step-title" id="{{ $fid }}-step-{{ $i }}" tabindex="-1">
                            <span class="pg-form__step-num">{{ $i + 1 }}/{{ count($steps) }}</span> {{ $step['title'] }}
                            @if (filled($step['hint']))
                                <span class="pg-form__step-hint">{{ $step['hint'] }}</span>
                            @endif
                        </legend>
                    @endif
                    <div class="pg-form__grid">
                        @foreach ($step['fields'] as $field)
                            @include('forms.partials.field', ['field' => $field, 'f' => $f, 'fid' => $fid])
                        @endforeach
                    </div>
                    <div class="pg-form__nav">
                        @if ($multi && $i > 0)
                            <button type="button" class="pg-btn pg-btn--ghost" data-pg-prev hidden>{{ __('forms.buttons.back') }}</button>
                        @endif
                        @if ($multi && $i < count($steps) - 1)
                            <button type="button" class="pg-btn" data-pg-next hidden>{{ __('forms.buttons.next') }}</button>
                        @else
                            <button type="submit" class="pg-btn pg-btn--lg pg-form__submit" data-pg-submit data-sending="{{ __('forms.buttons.sending') }}">{{ $schema->setting('submit_label', 'Trimite') }}</button>
                        @endif
                    </div>
                </fieldset>
            @endforeach

            @if ($schema->setting('submit_note'))
                <p class="pg-hint pg-form__note">{{ $schema->setting('submit_note') }}</p>
            @endif

            <script type="application/json" data-pg-form-config>{!! json_encode($f['config'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!}</script>
        </form>
    </div>
@endif
