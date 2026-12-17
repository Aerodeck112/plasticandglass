<?php

namespace App\View\Site;

use App\Models\Media;
use Illuminate\Support\Facades\Storage;

/**
 * Turns a Media record (+ its responsive variants) into <picture> sources.
 *
 * Understood variant keys: "webp_960", "avif_1600", "jpg_640", "w960" / "960" (format from the file extension),
 * or nested ["webp" => ["960" => path]].
 */
class Picture
{
    private const MIME = ['avif' => 'image/avif', 'webp' => 'image/webp', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png'];

    /**
     * @return array{src: string, width: ?int, height: ?int, alt: string, sources: list<array{type: string, srcset: string}>, fallbackSrcset: ?string}|null
     */
    public static function data(?Media $media): ?array
    {
        if ($media === null || blank($media->path) || ! $media->isImage()) {
            return null;
        }

        $disk = Storage::disk($media->disk ?: 'public');
        $byFormat = [];

        $add = function (string $format, int $width, mixed $path) use (&$byFormat, $disk): void {
            $format = strtolower($format) === 'jpeg' ? 'jpg' : strtolower($format);
            if ($width > 0 && is_string($path) && $path !== '' && isset(self::MIME[$format])) {
                $byFormat[$format][$width] = $disk->url($path);
            }
        };

        foreach ((array) $media->variants as $key => $value) {
            if (is_array($value)) {
                foreach ($value as $width => $path) {
                    $add((string) $key, (int) preg_replace('/\D/', '', (string) $width), $path);
                }

                continue;
            }
            if (preg_match('/^([a-z]+)[_-]?(\d+)w?$/i', (string) $key, $m) && isset(self::MIME[strtolower($m[1])])) {
                $add($m[1], (int) $m[2], $value);
            } elseif (preg_match('/(\d{2,5})/', (string) $key, $m) && is_string($value)) {
                $add(strtolower(pathinfo($value, PATHINFO_EXTENSION)), (int) $m[1], $value);
            }
        }

        $srcset = function (array $widths): string {
            ksort($widths);

            return implode(', ', array_map(fn ($url, $w) => $url.' '.$w.'w', $widths, array_keys($widths)));
        };

        $originalFormat = strtolower(pathinfo((string) $media->path, PATHINFO_EXTENSION));
        $originalFormat = $originalFormat === 'jpeg' ? 'jpg' : $originalFormat;

        $sources = [];
        foreach (['avif', 'webp'] as $format) {
            if (! empty($byFormat[$format]) && $format !== $originalFormat) {
                $sources[] = ['type' => self::MIME[$format], 'srcset' => $srcset($byFormat[$format])];
            }
        }

        $fallback = $byFormat[$originalFormat] ?? [];
        if ($fallback !== [] && $media->width) {
            $fallback[(int) $media->width] = $media->url;
        }

        return [
            'src' => (string) $media->url,
            'width' => $media->width ?: null,
            'height' => $media->height ?: null,
            'alt' => (string) ($media->alt ?? ''),
            'sources' => $sources,
            'fallbackSrcset' => $fallback === [] ? null : $srcset($fallback),
        ];
    }
}
