<?php

namespace App\Filament\Resources\Cms\FormDefinitionResource;

/**
 * Converts `form_definitions.schema` / `.settings` between the stored shape (see App\Services\Forms\FormCatalog)
 * and the admin editor state, WITHOUT losing keys the editor has no dedicated input for:
 * unknown keys of a step / field / option travel through the form as JSON in `_extra` and are merged back on save.
 */
class SchemaCodec
{
    public const STEP_KEYS = ['key', 'title', 'hint', 'fields'];

    public const FIELD_KEYS = [
        'name', 'type', 'label', 'required', 'placeholder', 'help', 'width', 'options', 'options_source',
        'show_if', 'required_if', 'accept', 'min_files', 'max_files', 'max_size_mb',
    ];

    public const OPTION_KEYS = ['value', 'label'];

    public const SETTING_KEYS = ['submit_label', 'submit_note'];

    /**
     * Stored schema → editor state (`steps` repeater items).
     *
     * @param  array<string, mixed>|null  $schema
     * @return array<int, array<string, mixed>>
     */
    public static function toForm(?array $schema): array
    {
        $steps = [];

        foreach (array_values((array) ($schema['steps'] ?? [])) as $step) {
            if (! is_array($step)) {
                continue;
            }

            $fields = [];

            foreach (array_values((array) ($step['fields'] ?? [])) as $field) {
                if (! is_array($field)) {
                    continue;
                }

                $options = [];

                foreach (array_values((array) ($field['options'] ?? [])) as $option) {
                    $option = is_array($option) ? $option : ['value' => (string) $option, 'label' => (string) $option];
                    $options[] = [
                        'value' => (string) ($option['value'] ?? ''),
                        'label' => (string) ($option['label'] ?? ($option['value'] ?? '')),
                        '_extra' => self::encode(array_diff_key($option, array_flip(self::OPTION_KEYS))),
                    ];
                }

                $fields[] = [
                    'name' => (string) ($field['name'] ?? ''),
                    'type' => (string) ($field['type'] ?? 'text'),
                    'label' => (string) ($field['label'] ?? ''),
                    'required' => (bool) ($field['required'] ?? false),
                    'placeholder' => $field['placeholder'] ?? null,
                    'help' => $field['help'] ?? null,
                    'width' => $field['width'] ?? 'full',
                    'options' => $options,
                    'options_source' => $field['options_source'] ?? null,
                    'show_if_field' => $field['show_if']['field'] ?? null,
                    'show_if_in' => array_values(array_map('strval', (array) ($field['show_if']['in'] ?? ($field['show_if']['equals'] ?? [])))),
                    'required_if_field' => $field['required_if']['field'] ?? null,
                    'required_if_in' => array_values(array_map('strval', (array) ($field['required_if']['in'] ?? ($field['required_if']['equals'] ?? [])))),
                    'accept' => array_values((array) ($field['accept'] ?? [])),
                    'min_files' => $field['min_files'] ?? null,
                    'max_files' => $field['max_files'] ?? null,
                    'max_size_mb' => $field['max_size_mb'] ?? null,
                    '_extra' => self::encode(array_diff_key($field, array_flip(self::FIELD_KEYS))),
                ];
            }

            $steps[] = [
                'key' => $step['key'] ?? null,
                'title' => (string) ($step['title'] ?? ''),
                'hint' => $step['hint'] ?? null,
                'fields' => $fields,
                '_extra' => self::encode(array_diff_key($step, array_flip(self::STEP_KEYS))),
            ];
        }

        return $steps;
    }

    /**
     * Editor state → stored schema.
     *
     * @param  array<int|string, mixed>  $steps
     * @return array{steps: array<int, array<string, mixed>>}
     */
    public static function fromForm(array $steps): array
    {
        $out = [];

        foreach (array_values($steps) as $step) {
            $fields = [];

            foreach (array_values((array) ($step['fields'] ?? [])) as $field) {
                $type = (string) ($field['type'] ?? 'text');
                $stored = self::decode($field['_extra'] ?? null);

                $stored['name'] = (string) ($field['name'] ?? '');
                $stored['type'] = $type;
                $stored['label'] = (string) ($field['label'] ?? '');
                $stored['required'] = (bool) ($field['required'] ?? false);

                foreach (['placeholder', 'help'] as $key) {
                    if (filled($field[$key] ?? null)) {
                        $stored[$key] = (string) $field[$key];
                    }
                }

                if (($field['width'] ?? 'full') === 'half') {
                    $stored['width'] = 'half';
                }

                if (in_array($type, FieldTypes::WITH_OPTIONS, true)) {
                    if (filled($field['options_source'] ?? null)) {
                        $stored['options_source'] = (string) $field['options_source'];
                    }

                    $options = [];

                    foreach (array_values((array) ($field['options'] ?? [])) as $option) {
                        if (blank($option['value'] ?? null)) {
                            continue;
                        }

                        $options[] = array_merge(self::decode($option['_extra'] ?? null), [
                            'value' => (string) $option['value'],
                            'label' => filled($option['label'] ?? null) ? (string) $option['label'] : (string) $option['value'],
                        ]);
                    }

                    $stored['options'] = $options;
                }

                foreach (['show_if', 'required_if'] as $condition) {
                    $values = array_values(array_filter(array_map('strval', (array) ($field[$condition.'_in'] ?? [])), fn (string $v): bool => $v !== ''));

                    if (filled($field[$condition.'_field'] ?? null) && $values !== []) {
                        $stored[$condition] = ['field' => (string) $field[$condition.'_field'], 'in' => $values];
                    }
                }

                if ($type === 'file') {
                    $stored['accept'] = array_values(array_intersect((array) ($field['accept'] ?? []), array_keys(FieldTypes::ACCEPT))) ?: ['image'];

                    foreach (['min_files', 'max_files', 'max_size_mb'] as $key) {
                        if (filled($field[$key] ?? null)) {
                            $stored[$key] = (int) $field[$key];
                        }
                    }
                }

                $fields[] = $stored;
            }

            $stored = self::decode($step['_extra'] ?? null);

            if (filled($step['key'] ?? null)) {
                $stored['key'] = (string) $step['key'];
            }

            $stored['title'] = (string) ($step['title'] ?? '');

            if (filled($step['hint'] ?? null)) {
                $stored['hint'] = (string) $step['hint'];
            }

            $stored['fields'] = $fields;
            $out[] = $stored;
        }

        return ['steps' => $out];
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    public static function encode(array $extra): ?string
    {
        return $extra === [] ? null : json_encode($extra, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    }

    /**
     * @return array<string, mixed>
     */
    public static function decode(mixed $json): array
    {
        if (is_array($json)) {
            return $json;
        }

        $decoded = is_string($json) && trim($json) !== '' ? json_decode($json, true) : null;

        return is_array($decoded) ? $decoded : [];
    }
}
