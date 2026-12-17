<?php

namespace App\Services\Forms;

use App\Models\FormDefinition;
use App\Models\Service;
use Illuminate\Support\Arr;

/**
 * Read-only view over a form definition (DB row or catalogue default). Single source of truth for both the
 * Blade renderer and the server-side validation.
 */
class FormSchema
{
    public const FILE = 'file';

    /** Field types that carry no submitted value. */
    public const DISPLAY_ONLY = ['ocr', 'info'];

    /** @var array<int, array<string, mixed>>|null */
    protected ?array $resolvedSteps = null;

    /**
     * @param  array<int, array<string, mixed>>  $steps
     * @param  array<string, mixed>  $settings
     */
    public function __construct(
        public readonly string $key,
        public readonly string $name,
        public readonly ?string $description,
        protected array $steps,
        public readonly array $settings = [],
        public readonly ?string $successMessage = null,
        public readonly ?FormDefinition $definition = null,
    ) {}

    public static function fromDefinition(FormDefinition $definition): self
    {
        $defaults = FormCatalog::get($definition->key) ?? [];

        return new self(
            key: $definition->key,
            name: $definition->name,
            description: $definition->description,
            steps: array_values((array) ($definition->schema['steps'] ?? [])),
            settings: array_merge((array) ($defaults['settings'] ?? []), (array) ($definition->settings ?? [])),
            successMessage: $definition->success_message,
            definition: $definition,
        );
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(string $key, array $data): self
    {
        return new self(
            key: $key,
            name: (string) ($data['name'] ?? $key),
            description: $data['description'] ?? null,
            steps: array_values((array) ($data['schema']['steps'] ?? [])),
            settings: (array) ($data['settings'] ?? []),
            successMessage: $data['success_message'] ?? null,
        );
    }

    public function setting(string $key, mixed $default = null): mixed
    {
        return Arr::get($this->settings, $key, $default);
    }

    /**
     * Steps with resolved options and sanitised field definitions.
     *
     * @return array<int, array<string, mixed>>
     */
    public function steps(): array
    {
        if ($this->resolvedSteps !== null) {
            return $this->resolvedSteps;
        }

        $steps = [];

        foreach ($this->steps as $index => $step) {
            $fields = [];

            foreach ((array) ($step['fields'] ?? []) as $field) {
                if (! is_array($field) || ! is_string($field['name'] ?? null) || ! preg_match('/^[a-z][a-z0-9_]{0,40}$/', $field['name'])) {
                    continue; // names are used as input names / array keys – never trust an edited schema blindly
                }

                $field['type'] = (string) ($field['type'] ?? 'text');
                $field['label'] = (string) ($field['label'] ?? $field['name']);
                $field['required'] = (bool) ($field['required'] ?? false);

                if (in_array($field['type'], ['select', 'radio', 'chips'], true)) {
                    $field['options'] = $this->resolveOptions($field);
                }

                $fields[] = $field;
            }

            $steps[] = [
                'key' => (string) ($step['key'] ?? 'pas-'.($index + 1)),
                'title' => (string) ($step['title'] ?? ''),
                'hint' => $step['hint'] ?? null,
                'fields' => $fields,
            ];
        }

        return $this->resolvedSteps = $steps;
    }

    public function isMultiStep(): bool
    {
        return count($this->steps()) > 1;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function fields(): array
    {
        return array_merge(...array_map(fn (array $step) => $step['fields'], $this->steps()), ...[[]]);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function field(string $name): ?array
    {
        foreach ($this->fields() as $field) {
            if ($field['name'] === $name) {
                return $field;
            }
        }

        return null;
    }

    /**
     * First field with the given semantic role (`map`).
     *
     * @return array<string, mixed>|null
     */
    public function fieldFor(string $role): ?array
    {
        foreach ($this->fields() as $field) {
            if (($field['map'] ?? null) === $role) {
                return $field;
            }
        }

        return null;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function fileFields(): array
    {
        return array_values(array_filter($this->fields(), fn (array $f) => $f['type'] === self::FILE));
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function valueFields(): array
    {
        return array_values(array_filter($this->fields(), fn (array $f) => $f['type'] !== self::FILE && ! in_array($f['type'], self::DISPLAY_ONLY, true)));
    }

    public function hasFiles(): bool
    {
        return $this->fileFields() !== [];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function isVisible(array $field, array $data): bool
    {
        return self::conditionHolds($field['show_if'] ?? null, $data);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function isRequired(array $field, array $data): bool
    {
        if (! $this->isVisible($field, $data)) {
            return false;
        }

        if ($field['required']) {
            return true;
        }

        return isset($field['required_if']) && self::conditionHolds($field['required_if'], $data);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function conditionHolds(mixed $condition, array $data): bool
    {
        if (! is_array($condition) || ! isset($condition['field'])) {
            return true;
        }

        $actual = $data[$condition['field']] ?? null;
        $expected = array_map('strval', (array) ($condition['in'] ?? ($condition['equals'] ?? [])));

        foreach ((array) $actual as $value) {
            if (is_scalar($value) && in_array((string) $value, $expected, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Option of a choice field by its submitted value.
     *
     * @return array<string, mixed>|null
     */
    public function option(string $fieldName, mixed $value): ?array
    {
        foreach ((array) ($this->field($fieldName)['options'] ?? []) as $option) {
            if (is_scalar($value) && (string) $option['value'] === (string) $value) {
                return $option;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $field
     * @return array<int, array<string, mixed>>
     */
    protected function resolveOptions(array $field): array
    {
        if (($field['options_source'] ?? null) === 'services') {
            try {
                $services = Service::query()->where('is_published', true)->orderBy('sort_order')->orderBy('title')->get(['slug', 'title', 'short_title']);
            } catch (\Throwable) {
                $services = collect();
            }

            if ($services->isNotEmpty()) {
                return $services->map(fn (Service $s) => ['value' => $s->slug, 'label' => $s->short_title ?: $s->title, 'service' => [$s->slug]])->all();
            }
        }

        $options = [];

        foreach ((array) ($field['options'] ?? []) as $option) {
            if (is_string($option)) {
                $option = ['value' => $option, 'label' => $option];
            }

            if (is_array($option) && isset($option['value']) && is_scalar($option['value']) && (string) $option['value'] !== '') {
                $option['value'] = (string) $option['value'];
                $option['label'] = (string) ($option['label'] ?? $option['value']);
                $options[] = $option;
            }
        }

        return $options;
    }
}
