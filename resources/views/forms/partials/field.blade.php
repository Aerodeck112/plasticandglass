@php
    /** @var array $field */
    $schema = $f['schema'];
    $name = $field['name'];
    $type = $field['type'];
    $inputId = $fid.'-'.$name;
    $value = $f['values'][$name] ?? null;
    $error = $f['errors']->first($name) ?: $f['errors']->first($name.'.*');
    $required = (bool) $field['required'];
    // Conditional fields are only required when visible: without JS the native attribute would block the form.
    $nativeRequired = $required && ! isset($field['show_if']);
    $describedBy = trim((filled($field['help'] ?? null) ? $inputId.'-hint ' : '').$inputId.'-error');
    $half = ($field['width'] ?? 'full') === 'half';
    $label = rtrim((string) $field['label'], ' *');
    $conditional = isset($field['show_if']) ? json_encode($field['show_if'], JSON_UNESCAPED_UNICODE) : null;
    $requiredIf = isset($field['required_if']) ? json_encode($field['required_if'], JSON_UNESCAPED_UNICODE) : null;
    $wrapperAttrs = 'data-pg-field="'.e($name).'" data-type="'.e($type).'"'
        .($conditional ? ' data-show-if="'.e($conditional).'"' : '')
        .($requiredIf ? ' data-required-if="'.e($requiredIf).'"' : '')
        .($required ? ' data-required' : '')
        .(filled($field['format'] ?? null) ? ' data-format="'.e($field['format']).'"' : '')
        .(filled($field['required_message'] ?? null) ? ' data-required-message="'.e($field['required_message']).'"' : '');
    $preselect = $f['service'] && in_array($field['map'] ?? null, ['service', 'services'], true) && blank($value)
        ? collect($field['options'] ?? [])->filter(fn ($o) => $o['value'] === $f['service'] || in_array($f['service'], (array) ($o['service'] ?? []), true))->pluck('value')->take(1)->all()
        : [];
@endphp

@switch($type)
    @case('ocr')
        @if ($f['ocr'])
            <div class="pg-alert pg-form__ocr pg-form__full" data-pg-ocr hidden>
                <strong class="pg-alert__title">{{ $label }}</strong>
                @if (filled($field['help'] ?? null))<p>{{ $field['help'] }}</p>@endif
                <p class="pg-form__ocr-status" data-pg-ocr-status role="status" aria-live="polite">{{ __('forms.ocr.waiting') }}</p>
            </div>
        @endif
        @break

    @case('consent')
    @case('marketing')
        <div class="pg-field pg-form__full @if ($error) pg-field--invalid @endif" {!! $wrapperAttrs !!}>
            <label class="pg-check" for="{{ $inputId }}">
                <input type="checkbox" id="{{ $inputId }}" name="{{ $name }}" value="1" @checked($type === 'consent' ? (bool) $value : false)
                    @if ($nativeRequired) required aria-required="true" @endif aria-describedby="{{ $inputId }}-error" @if ($error) aria-invalid="true" @endif>
                <span>
                    {{ $label }}@if ($required) <span class="pg-label__req" aria-hidden="true">*</span>@endif
                    @if ($type === 'consent')
                        <span class="pg-hint pg-form__consent-note">
                            {{ $f['consentNote'] }}
                            @if ($f['privacyUrl'])
                                {!! __('forms.consent.policy_sentence', ['link' => '<a href="'.e($f['privacyUrl']).'" target="_blank" rel="noopener">'.e(__('forms.consent.policy_link')).'</a>']) !!}
                            @endif
                        </span>
                    @endif
                </span>
            </label>
            <p class="pg-error" id="{{ $inputId }}-error" data-pg-error>{{ $error }}</p>
        </div>
        @break

    @case('chips')
    @case('radio')
        @php $selected = array_map('strval', (array) ($value ?? $preselect)); @endphp
        <fieldset class="pg-field pg-form__full @if ($error) pg-field--invalid @endif" {!! $wrapperAttrs !!} id="{{ $inputId }}" tabindex="-1"
            aria-describedby="{{ $describedBy }}" @if ($type === 'radio') role="radiogroup" @endif @if ($required) aria-required="true" @endif>
            <legend class="pg-label">{{ $label }}@if ($required) <span class="pg-label__req" aria-hidden="true">*</span>@endif</legend>
            @if (filled($field['help'] ?? null))<p class="pg-hint" id="{{ $inputId }}-hint">{{ $field['help'] }}</p>@endif
            <div class="pg-chips">
                @foreach ($field['options'] as $o => $option)
                    <label class="pg-chip">
                        <input type="{{ $type === 'chips' ? 'checkbox' : 'radio' }}" name="{{ $name }}{{ $type === 'chips' ? '[]' : '' }}" value="{{ $option['value'] }}"
                            @checked(in_array($option['value'], $selected, true)) @if ($type === 'radio' && $required) required @endif>
                        <span>{{ $option['label'] }}</span>
                    </label>
                @endforeach
            </div>
            <p class="pg-error" id="{{ $inputId }}-error" data-pg-error>{{ $error }}</p>
        </fieldset>
        @break

    @case('file')
        @php
            $accept = (array) ($field['accept'] ?? ['image', 'pdf']);
            $max = max(1, (int) ($field['max_files'] ?? 1));
            $min = max((int) ($field['min_files'] ?? 0), $required ? 1 : 0);
            $size = max(1, (int) ($field['max_size_mb'] ?? 10));
            $existing = $f['files'][$name] ?? [];
            $acceptAttr = implode(',', array_merge(in_array('image', $accept, true) ? ['image/*'] : [], in_array('pdf', $accept, true) ? ['application/pdf'] : []));
        @endphp
        <div class="pg-field pg-form__full pg-upload @if ($error) pg-field--invalid @endif" {!! $wrapperAttrs !!}
            data-pg-upload data-min="{{ $min }}" data-max="{{ $max }}" data-size="{{ $size }}" data-accept="{{ implode(',', $accept) }}"
            @if (! empty($field['ocr_source'])) data-ocr-source @endif>
            <label class="pg-label" for="{{ $inputId }}" id="{{ $inputId }}-label">{{ $label }}@if ($required) <span class="pg-label__req" aria-hidden="true">*</span>@endif</label>
            @if (filled($field['help'] ?? null))<p class="pg-hint" id="{{ $inputId }}-hint">{{ $field['help'] }}</p>@endif

            <ul class="pg-upload__list" data-pg-upload-list aria-label="{{ __('forms.upload.uploaded') }}" @if ($existing === []) hidden @endif>
                @foreach ($existing as $file)
                    <li class="pg-upload__item is-done" data-id="{{ $file['id'] }}" data-image="{{ $file['image'] ? '1' : '0' }}">
                        <span class="pg-upload__thumb" aria-hidden="true">{{ $file['image'] ? 'IMG' : 'PDF' }}</span>
                        <span class="pg-upload__name">{{ $file['name'] }}</span>
                        <span class="pg-upload__meta">{{ number_format($file['size'] / 1048576, 1, ',', '.') }} MB</span>
                        <button type="submit" class="pg-btn pg-btn--quiet pg-btn--sm" data-pg-upload-remove formnovalidate
                            formaction="{{ route('forms.uploads.remove', ['form' => $f['key'], 'upload' => $file['id']]) }}">{{ __('forms.buttons.remove') }}</button>
                    </li>
                @endforeach
            </ul>

            <div class="pg-dropzone" data-pg-dropzone>
                <span class="pg-dropzone__text" data-pg-dropzone-text hidden>{{ __('forms.upload.drop') }}</span>
                <input class="pg-upload__input" type="file" id="{{ $inputId }}" name="{{ $name }}{{ $max > 1 ? '[]' : '' }}" accept="{{ $acceptAttr }}"
                    @if ($max > 1) multiple @endif aria-describedby="{{ $describedBy }}" data-pg-upload-input
                    @if ($min > 0 && count($existing) < $min) required @endif>
                <span class="pg-upload__buttons" data-pg-upload-buttons hidden>
                    <button type="button" class="pg-btn pg-btn--secondary pg-btn--sm" data-pg-upload-pick>{{ $field['button'] ?? __('forms.buttons.choose_files') }}</button>
                    @if (! empty($field['capture']) && in_array('image', $accept, true))
                        <button type="button" class="pg-btn pg-btn--ghost pg-btn--sm" data-pg-upload-camera>{{ __('forms.buttons.take_photo') }}</button>
                    @endif
                </span>
                <span class="pg-hint">{{ trans_choice('forms.upload.limits', $max, ['max' => $max, 'size' => $size]) }}</span>
            </div>
            <p class="pg-hint pg-upload__count" data-pg-upload-count aria-live="polite" hidden></p>
            <p class="pg-hint pg-upload__saved" data-pg-upload-saved hidden>{{ __('forms.upload.saved_note') }}</p>
            <p class="pg-error" id="{{ $inputId }}-error" data-pg-error>{{ $error }}</p>
        </div>
        @break

    @default
        <div class="pg-field @if (! $half) pg-form__full @endif @if ($error) pg-field--invalid @endif" {!! $wrapperAttrs !!}>
            <label class="pg-label" for="{{ $inputId }}">{{ $label }}@if ($required) <span class="pg-label__req" aria-hidden="true">*</span>@endif</label>
            @if ($type === 'textarea')
                <textarea class="pg-textarea" id="{{ $inputId }}" name="{{ $name }}" rows="5"
                    @if (filled($field['placeholder'] ?? null)) placeholder="{{ $field['placeholder'] }}" @endif
                    maxlength="{{ (int) ($field['maxlength'] ?? 2000) }}" @if ($nativeRequired) required aria-required="true" @endif
                    aria-describedby="{{ $describedBy }}" @if ($error) aria-invalid="true" @endif>{{ is_string($value) ? $value : '' }}</textarea>
            @elseif ($type === 'select')
                @php $selected = is_string($value) ? $value : ($preselect[0] ?? ''); @endphp
                <select class="pg-select" id="{{ $inputId }}" name="{{ $name }}" @if ($nativeRequired) required aria-required="true" @endif
                    aria-describedby="{{ $describedBy }}" @if ($error) aria-invalid="true" @endif>
                    <option value="">{{ __('forms.choose') }}</option>
                    @foreach ($field['options'] as $option)
                        <option value="{{ $option['value'] }}" @selected($selected === $option['value'])>{{ $option['label'] }}</option>
                    @endforeach
                </select>
            @else
                @php
                    $format = $field['format'] ?? null;
                    $htmlType = match (true) {
                        $type === 'email' => 'email',
                        $type === 'tel' => 'tel',
                        $type === 'date' => 'date',
                        $type === 'number' => 'text',
                        default => 'text',
                    };
                    [$dateMin, $dateMax, $closed] = [null, null, null];
                    if ($format === 'future_workday') {
                        [$a, $b] = \App\Services\Forms\FormValidator::workdayRange($schema);
                        [$dateMin, $dateMax] = [$a->format('Y-m-d'), $b->format('Y-m-d')];
                        $closed = implode(',', \App\Services\Forms\FormValidator::closedWeekdays($schema));
                    } elseif ($format === 'past_date') {
                        [$dateMin, $dateMax] = [today()->subYears(10)->format('Y-m-d'), today()->format('Y-m-d')];
                    }
                    [$yearMin, $yearMax] = $format === 'year' ? \App\Services\Forms\FormValidator::yearRange($field) : [null, null];
                @endphp
                <input class="pg-input" type="{{ $htmlType }}" id="{{ $inputId }}" name="{{ $name }}" value="{{ is_string($value) ? $value : '' }}"
                    @if (filled($field['placeholder'] ?? null)) placeholder="{{ $field['placeholder'] }}" @endif
                    @if ($type !== 'date') maxlength="{{ $format === 'year' ? 4 : (int) ($field['maxlength'] ?? 255) }}" @endif
                    @if (filled($field['autocomplete'] ?? null)) autocomplete="{{ $field['autocomplete'] }}" @endif
                    @if (filled($field['inputmode'] ?? null)) inputmode="{{ $field['inputmode'] }}" @elseif ($type === 'tel') inputmode="tel" @endif
                    @if (filled($field['autocapitalize'] ?? null)) autocapitalize="{{ $field['autocapitalize'] }}" spellcheck="false" autocorrect="off" @endif
                    @if ($format === 'year') pattern="[0-9]{4}" data-min="{{ $yearMin }}" data-max="{{ $yearMax }}" @endif
                    @if ($dateMin) min="{{ $dateMin }}" max="{{ $dateMax }}" @endif
                    @if ($closed !== null) data-closed-weekdays="{{ $closed }}" @endif
                    @if (($field['map'] ?? null) === 'plate') data-pg-plate @endif
                    @if (($field['map'] ?? null) === 'vin') data-pg-vin @endif
                    @if ($nativeRequired) required aria-required="true" @endif
                    aria-describedby="{{ $describedBy }}" @if ($error) aria-invalid="true" @endif>
            @endif
            @if (filled($field['help'] ?? null))<p class="pg-hint" id="{{ $inputId }}-hint">{{ $field['help'] }}</p>@endif
            <p class="pg-error" id="{{ $inputId }}-error" data-pg-error>{{ $error }}</p>
        </div>
@endswitch
