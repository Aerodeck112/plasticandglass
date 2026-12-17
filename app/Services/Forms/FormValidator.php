<?php

namespace App\Services\Forms;

use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * Turns a FormSchema into cleaned input + Laravel validation rules. The browser gets the same constraints as
 * data attributes (see resources/views/forms/partials/field.blade.php) but only this class is authoritative.
 */
class FormValidator
{
    /**
     * Keeps only the values of visible, known fields and normalises them (phone → E.164, plate/VIN upper-case…).
     * Values of hidden conditional fields are dropped, so they are never stored.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function clean(FormSchema $schema, array $input): array
    {
        $data = [];

        // First pass: raw values of controlling fields are needed to evaluate conditions.
        foreach ($schema->valueFields() as $field) {
            $data[$field['name']] = $this->cleanValue($field, $input[$field['name']] ?? null);
        }

        foreach ($schema->valueFields() as $field) {
            if (! $schema->isVisible($field, $data)) {
                unset($data[$field['name']]);
            }
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $field
     */
    protected function cleanValue(array $field, mixed $value): mixed
    {
        if ($field['type'] === 'chips') {
            $values = [];

            foreach ((array) $value as $item) {
                $item = Normalizer::text($item);

                if ($item !== null) {
                    $values[$item] = $item;
                }
            }

            return array_values($values);
        }

        if (in_array($field['type'], ['consent', 'marketing'], true)) {
            return in_array($value, [1, '1', true, 'on', 'yes'], true);
        }

        $value = Normalizer::text($value);

        if ($value === null) {
            return null;
        }

        return match ($field['format'] ?? ($field['type'] === 'email' ? 'email' : null)) {
            'phone' => Normalizer::phone($value) ?? $value,
            'plate' => Normalizer::plate($value) ?? $value,
            'vin' => Normalizer::vin($value) ?? $value,
            'cui' => Normalizer::cui($value) ?? $value,
            'email' => mb_strtolower($value),
            default => $value,
        };
    }

    /**
     * @param  array<string, mixed>  $data  cleaned data
     * @return array<string, array<int, mixed>>
     */
    public function rules(FormSchema $schema, array $data): array
    {
        $rules = [];

        foreach ($schema->valueFields() as $field) {
            if (! $schema->isVisible($field, $data)) {
                continue;
            }

            $name = $field['name'];
            $required = $schema->isRequired($field, $data);
            $max = (int) ($field['maxlength'] ?? 255);

            switch ($field['type']) {
                case 'consent':
                    $rules[$name] = $required ? ['accepted'] : ['boolean'];

                    continue 2;
                case 'marketing':
                    $rules[$name] = ['boolean'];

                    continue 2;
                case 'chips':
                    $rules[$name] = array_filter([$required ? 'required' : 'nullable', 'array', $required ? 'min:1' : null, 'max:'.max(1, count($field['options']))]);
                    $rules[$name.'.*'] = ['string', Rule::in(array_column($field['options'], 'value'))];

                    continue 2;
                case 'select':
                case 'radio':
                    $rules[$name] = [$required ? 'required' : 'nullable', 'string', Rule::in(array_column($field['options'], 'value'))];

                    continue 2;
            }

            $rule = [$required ? 'required' : 'nullable', 'string', 'max:'.$max];

            if ($field['type'] === 'email') {
                $rule[] = 'email:rfc';
            }

            if ($field['type'] === 'date') {
                $rule[] = 'date_format:Y-m-d';
            }

            if ($check = $this->formatRule($schema, $field)) {
                $rule[] = $check;
            }

            $rules[$name] = $rule;
        }

        return $rules;
    }

    /**
     * @param  array<string, mixed>  $field
     */
    protected function formatRule(FormSchema $schema, array $field): ?Closure
    {
        $format = $field['format'] ?? null;

        return match ($format) {
            'phone' => fn (string $attribute, mixed $value, Closure $fail) => Normalizer::phone((string) $value) === null ? $fail(__('forms.validation.phone')) : null,
            'plate' => fn (string $attribute, mixed $value, Closure $fail) => Normalizer::isPlausiblePlate(Normalizer::plate((string) $value)) ? null : $fail(__('forms.validation.plate')),
            'vin' => fn (string $attribute, mixed $value, Closure $fail) => Normalizer::isValidVin(Normalizer::vin((string) $value)) ? null : $fail(__('forms.validation.vin')),
            'cui' => fn (string $attribute, mixed $value, Closure $fail) => Normalizer::cui((string) $value) === null ? $fail(__('forms.validation.cui')) : null,
            'year' => function (string $attribute, mixed $value, Closure $fail) use ($field): void {
                [$min, $max] = self::yearRange($field);

                if (! preg_match('/^\d{4}$/', (string) $value) || (int) $value < $min || (int) $value > $max) {
                    $fail(__('forms.validation.year', ['min' => $min, 'max' => $max]));
                }
            },
            'future_workday' => function (string $attribute, mixed $value, Closure $fail) use ($schema): void {
                $date = self::parseDate($value);
                [$min, $max] = self::workdayRange($schema);

                if (! $date || $date->lt($min) || $date->gt($max)) {
                    $fail(__('forms.validation.date_range', ['min' => $min->format('d.m.Y'), 'max' => $max->format('d.m.Y')]));
                } elseif (in_array($date->dayOfWeek, self::closedWeekdays($schema), true)) {
                    $fail(__('forms.validation.workday'));
                }
            },
            'past_date' => function (string $attribute, mixed $value, Closure $fail): void {
                $date = self::parseDate($value);

                if (! $date || $date->gt(today()) || $date->lt(today()->subYears(10))) {
                    $fail(__('forms.validation.past_date'));
                }
            },
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $field
     * @return array{0: int, 1: int}
     */
    public static function yearRange(array $field): array
    {
        return [(int) ($field['min'] ?? 1950), (int) ($field['max'] ?? ((int) now()->format('Y') + 1))];
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    public static function workdayRange(FormSchema $schema): array
    {
        return [today()->addDay(), today()->addDays(max(1, (int) $schema->setting('max_days_ahead', 90)))];
    }

    /**
     * @return array<int, int> 0 = Sunday … 6 = Saturday
     */
    public static function closedWeekdays(FormSchema $schema): array
    {
        return array_values(array_unique(array_map('intval', array_filter((array) $schema->setting('closed_weekdays', [6, 0]), 'is_numeric'))));
    }

    protected static function parseDate(mixed $value): ?Carbon
    {
        try {
            return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? Carbon::createFromFormat('Y-m-d', $value)->startOfDay() : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @return array<string, string>
     */
    public function messages(FormSchema $schema): array
    {
        $messages = [
            'required' => __('forms.validation.required'),
            'accepted' => __('forms.validation.accepted'),
            'email' => __('forms.validation.email'),
            'max' => __('forms.validation.max'),
            'string' => __('forms.validation.invalid'),
            'array' => __('forms.validation.invalid'),
            'boolean' => __('forms.validation.invalid'),
            'in' => __('forms.validation.in'),
            'date_format' => __('forms.validation.date'),
            'min' => __('forms.validation.required'),
        ];

        foreach ($schema->valueFields() as $field) {
            if (filled($field['required_message'] ?? null)) {
                $messages[$field['name'].'.required'] = $field['required_message'];
                $messages[$field['name'].'.min'] = $field['required_message'];
            }

            if ($field['type'] === 'chips' || $field['type'] === 'select' || $field['type'] === 'radio') {
                $messages[$field['name'].'.required'] ??= __('forms.validation.choose');
                $messages[$field['name'].'.min'] ??= __('forms.validation.choose');
            }
        }

        return $messages;
    }

    /**
     * @return array<string, string>
     */
    public function attributes(FormSchema $schema): array
    {
        $attributes = [];

        foreach ($schema->fields() as $field) {
            $attributes[$field['name']] = self::plainLabel($field);
            $attributes[$field['name'].'.*'] = self::plainLabel($field);
        }

        return $attributes;
    }

    /**
     * @param  array<string, mixed>  $field
     */
    public static function plainLabel(array $field): string
    {
        if (in_array($field['type'], ['consent', 'marketing'], true)) {
            return __('forms.labels.'.$field['type']);
        }

        return trim((string) preg_replace('/\s*\((opțional|optional)\)\s*$/iu', '', rtrim((string) $field['label'], ' *?')));
    }
}
