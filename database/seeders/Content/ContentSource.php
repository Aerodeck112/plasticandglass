<?php

namespace Database\Seeders\Content;

use RuntimeException;

/**
 * Reads the editorial source files shipped in resources/content (plain PHP arrays, Romanian copy).
 */
class ContentSource
{
    public static function path(string $relative = ''): string
    {
        return resource_path('content'.($relative === '' ? '' : DIRECTORY_SEPARATOR.$relative));
    }

    /**
     * @return array<int|string, mixed>
     */
    public static function load(string $name): array
    {
        $file = self::path($name.'.php');

        if (! is_file($file)) {
            throw new RuntimeException("Missing content source: {$name}.php");
        }

        return require $file;
    }

    /**
     * Blog articles, ordered by file name.
     *
     * @return list<array<string, mixed>>
     */
    public static function posts(): array
    {
        $files = glob(self::path('posts'.DIRECTORY_SEPARATOR.'*.php')) ?: [];
        sort($files);

        return array_map(static fn (string $file): array => require $file, $files);
    }

    /**
     * Every piece of public copy as [label => text]; used by the content lint test.
     *
     * @return array<string, string>
     */
    public static function allText(): array
    {
        $out = [];

        foreach (['services', 'pages', 'legal', 'site', 'media'] as $name) {
            $out[$name] = self::flatten(self::load($name));
        }

        foreach (self::posts() as $post) {
            $out['posts/'.$post['slug']] = self::flatten($post);
        }

        return $out;
    }

    protected static function flatten(mixed $value): string
    {
        if (is_array($value)) {
            return implode("\n", array_map(self::flatten(...), $value));
        }

        return is_scalar($value) ? (string) $value : '';
    }
}
