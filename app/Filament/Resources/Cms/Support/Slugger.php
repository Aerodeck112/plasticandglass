<?php

namespace App\Filament\Resources\Cms\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * URL slugs with Romanian transliteration (ă→a, â→a, î→i, ș/ş→s, ț/ţ→t) and uniqueness per table.
 */
class Slugger
{
    public const TRANSLITERATION = [
        'ă' => 'a', 'â' => 'a', 'î' => 'i', 'ș' => 's', 'ş' => 's', 'ț' => 't', 'ţ' => 't',
        'Ă' => 'A', 'Â' => 'A', 'Î' => 'I', 'Ș' => 'S', 'Ş' => 'S', 'Ț' => 'T', 'Ţ' => 'T',
    ];

    public static function slugify(?string $text): string
    {
        return Str::limit(Str::slug(strtr((string) $text, self::TRANSLITERATION)), 180, '');
    }

    /**
     * First free slug for the model's table: "titlu", "titlu-2", "titlu-3" …
     *
     * @param  class-string<Model>  $model
     */
    public static function unique(string $model, string $base, int|string|null $ignoreId = null, string $column = 'slug'): string
    {
        $base = $base !== '' ? $base : 'element';
        $slug = $base;
        $suffix = 2;

        while ($model::query()
            ->where($column, $slug)
            ->when($ignoreId !== null, fn ($query) => $query->whereKeyNot($ignoreId))
            ->exists()) {
            $slug = $base.'-'.$suffix++;
        }

        return $slug;
    }

    /**
     * Fill / normalise the slug of a record before it is saved (called from model `saving` listeners).
     */
    public static function apply(Model $record, string $source = 'title', string $column = 'slug'): void
    {
        $current = (string) $record->getAttribute($column);

        if (trim($current) !== '' && ! $record->isDirty($column) && $record->exists) {
            return;
        }

        $base = self::slugify(trim($current) !== '' ? $current : (string) $record->getAttribute($source));

        $record->setAttribute($column, self::unique($record::class, $base, $record->exists ? $record->getKey() : null, $column));
    }
}
