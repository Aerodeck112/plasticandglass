<?php

namespace App\Models;

use App\Support\Concerns\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Definition of a public (multi-step) form. `schema` = {"steps":[{"title":…,"fields":[{type,label,name,required,options,conditions,accept,max_files,…}]}]}.
 *
 * Table: `form_definitions`
 */
class FormDefinition extends Model
{
    use Auditable, HasFactory;

    /**
     * Mirrors the database column defaults so new instances are complete before being refreshed.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_active' => true,
    ];

    protected $fillable = [
        'key',
        'name',
        'description',
        'schema',
        'settings',
        'success_message',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'schema' => 'array',
            'settings' => 'array',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<FormSubmission, $this>
     */
    public function submissions(): HasMany
    {
        return $this->hasMany(FormSubmission::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public static function findByKey(string $key): ?self
    {
        return static::query()->where('key', $key)->first();
    }

    /**
     * Flat list of all field definitions across steps.
     *
     * @return array<int, array<string, mixed>>
     */
    public function fields(): array
    {
        $fields = [];

        foreach ((array) ($this->schema['steps'] ?? []) as $step) {
            foreach ((array) ($step['fields'] ?? []) as $field) {
                $fields[] = $field;
            }
        }

        return $fields;
    }
}
