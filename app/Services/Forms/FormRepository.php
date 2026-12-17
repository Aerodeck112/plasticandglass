<?php

namespace App\Services\Forms;

use App\Models\FormDefinition;

/**
 * Resolves a form by key: the administrator-editable `form_definitions` row wins; the code catalogue is the
 * fallback while a form has not been seeded. A definition switched off in the CMS is not available at all.
 */
class FormRepository
{
    /** @var array<string, FormSchema|null> */
    protected array $cache = [];

    public function find(string $key): ?FormSchema
    {
        if (array_key_exists($key, $this->cache)) {
            return $this->cache[$key];
        }

        if (! preg_match('/^[a-z0-9][a-z0-9-]{0,62}$/', $key)) {
            return null;
        }

        try {
            $definition = FormDefinition::findByKey($key);
        } catch (\Throwable) {
            $definition = null; // table not migrated yet (installer)
        }

        if ($definition) {
            $schema = $definition->is_active ? FormSchema::fromDefinition($definition) : null;
        } else {
            $default = FormCatalog::get($key);
            $schema = $default ? FormSchema::fromArray($key, $default) : null;
        }

        return $this->cache[$key] = ($schema && $schema->valueFields() !== [] ? $schema : null);
    }

    public function findOrFail(string $key): FormSchema
    {
        return $this->find($key) ?? abort(404);
    }

    public function flush(): void
    {
        $this->cache = [];
    }
}
