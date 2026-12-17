<?php

namespace App\Services\Media;

use App\Models\Media;
use GdImage;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use SplFileInfo;
use Throwable;

/**
 * Public media library service (disk `public`).
 *
 * Every stored image is:
 *  - identified by its real content type (finfo), never by the client supplied name / MIME;
 *  - decoded with GD (a file that is not a real image is rejected) and RE-ENCODED, which strips EXIF / GPS / comments
 *    and neutralises polyglot payloads appended to or hidden inside the file;
 *  - saved under a random name with the extension that matches the detected type;
 *  - accompanied by responsive WebP variants (and AVIF when the GD build supports it).
 * SVG files are sanitised (see SvgSanitizer) or rejected.
 *
 * `media.variants` structure (consumed by Media::variantUrl()):
 *   {"webp_480": "media/2027/01/<name>_480.webp", "webp_768": "…", "webp_1200": "…", "webp_1920": "…", "avif_480": "…", …}
 * Only widths not larger than the original are generated (no upscaling); an image narrower than 480px gets a single
 * `webp_<own width>` variant.
 */
class MediaManager
{
    public const DISK = 'public';

    public const VARIANT_WIDTHS = [480, 768, 1200, 1920];

    /** Detected MIME type => stored extension. */
    public const ALLOWED_MIMES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/avif' => 'avif',
        'image/gif' => 'gif',
        'image/svg+xml' => 'svg',
    ];

    /** Extensions accepted by the directory import. */
    public const IMPORT_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp', 'avif', 'gif', 'svg'];

    public const MAX_BYTES = 20 * 1024 * 1024;

    /** Decoding guard for shared hosting memory limits (width × height). */
    public const MAX_PIXELS = 50_000_000;

    /** The stored original is scaled down to this longest edge. */
    public const MAX_EDGE = 4000;

    public function __construct(protected SvgSanitizer $svgSanitizer) {}

    /**
     * Validate and store an uploaded file, returning the new Media row.
     *
     * @param  array{alt?: ?string, title?: ?string}  $attributes
     *
     * @throws MediaException when the file is not an acceptable image
     */
    public function store(UploadedFile $file, ?string $folder = null, ?int $uploadedBy = null, array $attributes = []): Media
    {
        if (! $file->isValid()) {
            throw MediaException::make('upload_failed');
        }

        return $this->storeFromPath($file->getRealPath(), $file->getClientOriginalName(), $folder, $uploadedBy, $attributes);
    }

    /**
     * Validate and store a local file (used by `media:import` and by other modules).
     *
     * @param  array{alt?: ?string, title?: ?string}  $attributes
     *
     * @throws MediaException
     */
    public function storeFromPath(string $path, ?string $originalName = null, ?string $folder = null, ?int $uploadedBy = null, array $attributes = []): Media
    {
        if (! is_file($path) || ! is_readable($path)) {
            throw MediaException::make('unreadable');
        }

        $size = (int) filesize($path);

        if ($size === 0) {
            throw MediaException::make('empty');
        }

        if ($size > self::MAX_BYTES) {
            throw MediaException::make('too_large', ['max' => (int) (self::MAX_BYTES / 1024 / 1024)]);
        }

        $mime = $this->detectMime($path);

        if (! isset(self::ALLOWED_MIMES[$mime])) {
            throw MediaException::make('type_not_allowed');
        }

        $extension = self::ALLOWED_MIMES[$mime];
        $basePath = $this->newBasePath();
        $written = [];

        try {
            if ($mime === 'image/svg+xml') {
                [$width, $height, $variants] = $this->writeSvg($path, $basePath.'.svg', $written);
            } else {
                [$width, $height, $variants] = $this->writeRaster($path, $mime, $basePath, $extension, $written);
            }

            $storedPath = $basePath.'.'.$extension;
            $originalName = $this->cleanOriginalName($originalName ?: basename($path), $extension);

            return Media::query()->create([
                'disk' => self::DISK,
                'path' => $storedPath,
                'filename' => $originalName,
                'mime' => $mime,
                'size' => (int) $this->disk()->size($storedPath),
                'width' => $width,
                'height' => $height,
                'alt' => $this->limit($attributes['alt'] ?? null),
                'title' => $this->limit($attributes['title'] ?? null),
                'variants' => $variants ?: null,
                'folder' => self::normalizeFolder($folder),
                'uploaded_by' => $uploadedBy,
            ]);
        } catch (Throwable $exception) {
            // Never leave half-written files behind.
            $this->disk()->delete($written);

            throw $exception instanceof MediaException ? $exception : MediaException::make('processing_failed', [], $exception);
        }
    }

    /**
     * Delete the row together with the original file and every variant.
     */
    public function delete(Media $media): void
    {
        $paths = array_values(array_filter(array_merge([$media->path], array_values((array) $media->variants))));

        $media->delete();

        Storage::disk($media->disk ?: self::DISK)->delete($paths);
    }

    /**
     * Import every image of a directory (recursively). Files already imported into the same folder (same original
     * file name) are skipped unless $force is true.
     *
     * @return array{imported: array<int, Media>, skipped: array<int, string>, failed: array<string, string>}
     */
    public function importDirectory(string $directory, ?string $folder = null, bool $force = false, ?int $uploadedBy = null): array
    {
        $result = ['imported' => [], 'skipped' => [], 'failed' => []];

        if (! is_dir($directory)) {
            throw MediaException::make('directory_missing');
        }

        $folder = self::normalizeFolder($folder);

        $files = collect(new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS)))
            ->filter(fn (SplFileInfo $file): bool => $file->isFile() && in_array(strtolower($file->getExtension()), self::IMPORT_EXTENSIONS, true))
            ->sortBy(fn (SplFileInfo $file): string => $file->getPathname())
            ->values();

        foreach ($files as $file) {
            /** @var SplFileInfo $file */
            $relative = ltrim(Str::after($file->getPathname(), rtrim($directory, '/\\')), '/\\');

            try {
                $mime = $this->detectMime($file->getPathname());
                $name = $this->cleanOriginalName($file->getFilename(), self::ALLOWED_MIMES[$mime] ?? strtolower($file->getExtension()));

                if (! $force && Media::query()->where('filename', $name)->where('folder', $folder)->exists()) {
                    $result['skipped'][] = $relative;

                    continue;
                }

                $result['imported'][] = $this->storeFromPath($file->getPathname(), $file->getFilename(), $folder, $uploadedBy);
            } catch (MediaException $exception) {
                $result['failed'][$relative] = $exception->getMessage();
            }
        }

        return $result;
    }

    /**
     * `srcset` value built from the stored variants of one format ("webp" or "avif"), e.g. "…_480.webp 480w, …_768.webp 768w".
     */
    public function srcset(Media $media, string $format = 'webp'): string
    {
        $candidates = [];

        foreach ((array) $media->variants as $key => $path) {
            if (preg_match('/^'.preg_quote($format, '/').'_(\d+)$/', (string) $key, $match)) {
                $candidates[(int) $match[1]] = Storage::disk($media->disk ?: self::DISK)->url($path).' '.$match[1].'w';
            }
        }

        ksort($candidates);

        return implode(', ', $candidates);
    }

    /**
     * Folder names: lower-case path segments made of letters, digits, "-" and "_" (e.g. "servicii/parbrize").
     */
    public static function normalizeFolder(?string $folder): ?string
    {
        $segments = array_filter(array_map(
            fn (string $segment): string => Str::slug($segment),
            preg_split('#[/\\\\]+#', (string) $folder) ?: [],
        ));

        $folder = Str::limit(implode('/', $segments), 128, '');

        return $folder === '' ? null : $folder;
    }

    /**
     * Whether this PHP build can write AVIF variants.
     */
    public function supportsAvif(): bool
    {
        return function_exists('imageavif') && function_exists('imagecreatefromavif');
    }

    /**
     * Content based MIME detection (finfo); SVG is recognised by its root element because libmagic reports
     * small SVG files inconsistently (image/svg+xml, text/xml, text/plain, text/html …).
     */
    public function detectMime(string $path): string
    {
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = strtolower((string) $finfo->file($path));

        if (in_array($mime, ['image/svg+xml', 'image/svg', 'text/xml', 'application/xml', 'text/plain', 'text/html'], true)) {
            $head = (string) file_get_contents($path, false, null, 0, 4096);
            $head = preg_replace('/^\xEF\xBB\xBF/', '', $head) ?? '';
            $head = preg_replace('/<\?xml.*?\?>|<!--.*?-->|<!DOCTYPE[^>\[]*(\[[^\]]*\])?[^>]*>/is', '', $head) ?? '';

            return preg_match('/^\s*<svg[\s>]/i', $head) ? 'image/svg+xml' : $mime;
        }

        return match ($mime) {
            'image/jpg', 'image/pjpeg' => 'image/jpeg',
            'image/x-png' => 'image/png',
            default => $mime,
        };
    }

    /**
     * @param  array<int, string>  $written
     * @return array{0: ?int, 1: ?int, 2: array<string, string>}
     */
    protected function writeSvg(string $source, string $target, array &$written): array
    {
        $clean = $this->svgSanitizer->sanitize((string) file_get_contents($source));

        if ($clean === null) {
            throw MediaException::make('svg_rejected');
        }

        $this->put($target, $clean, $written);

        [$width, $height] = $this->svgSanitizer->dimensions($clean);

        return [$width, $height, []];
    }

    /**
     * @param  array<int, string>  $written
     * @return array{0: int, 1: int, 2: array<string, string>}
     */
    protected function writeRaster(string $source, string $mime, string $basePath, string $extension, array &$written): array
    {
        $info = @getimagesize($source);

        if ($info === false || $info[0] < 1 || $info[1] < 1) {
            throw MediaException::make('not_an_image');
        }

        if ($info[0] * $info[1] > self::MAX_PIXELS) {
            throw MediaException::make('too_many_pixels');
        }

        $image = $this->decode($source, $mime);

        try {
            if ($mime === 'image/jpeg') {
                $image = $this->applyExifOrientation($image, $source);
            }

            $image = $this->prepare($image);

            if (max(imagesx($image), imagesy($image)) > self::MAX_EDGE) {
                $ratio = self::MAX_EDGE / max(imagesx($image), imagesy($image));
                $image = $this->resize($image, max(1, (int) round(imagesx($image) * $ratio)), max(1, (int) round(imagesy($image) * $ratio)));
            }

            $width = imagesx($image);
            $height = imagesy($image);

            // Re-encoded original: metadata (EXIF, GPS, ICC comments) and any trailing payload are gone.
            $this->put($basePath.'.'.$extension, $this->encode($image, $extension), $written);

            $variants = [];
            $widths = array_values(array_filter(self::VARIANT_WIDTHS, fn (int $w): bool => $w <= $width));

            if ($widths === []) {
                $widths = [$width];
            }

            foreach ($widths as $variantWidth) {
                $scaled = $variantWidth === $width
                    ? $image
                    : $this->resize($image, $variantWidth, max(1, (int) round($height * $variantWidth / $width)), keepSource: true);

                $variantPath = $basePath.'_'.$variantWidth.'.webp';
                $this->put($variantPath, $this->encode($scaled, 'webp'), $written);
                $variants['webp_'.$variantWidth] = $variantPath;

                if ($this->supportsAvif()) {
                    $avifPath = $basePath.'_'.$variantWidth.'.avif';
                    $this->put($avifPath, $this->encode($scaled, 'avif'), $written);
                    $variants['avif_'.$variantWidth] = $avifPath;
                }

                if ($scaled !== $image) {
                    imagedestroy($scaled);
                }
            }

            return [$width, $height, $variants];
        } finally {
            if ($image instanceof GdImage) {
                imagedestroy($image);
            }
        }
    }

    protected function decode(string $source, string $mime): GdImage
    {
        $decoder = match ($mime) {
            'image/jpeg' => 'imagecreatefromjpeg',
            'image/png' => 'imagecreatefrompng',
            'image/webp' => 'imagecreatefromwebp',
            'image/gif' => 'imagecreatefromgif',
            'image/avif' => 'imagecreatefromavif',
            default => null,
        };

        if ($decoder === null || ! function_exists($decoder)) {
            throw MediaException::make($mime === 'image/avif' ? 'avif_unsupported' : 'type_not_allowed');
        }

        $image = @$decoder($source);

        if (! $image instanceof GdImage) {
            throw MediaException::make('not_an_image');
        }

        return $image;
    }

    /**
     * True colour canvas with alpha preserved (palette PNG / GIF are converted).
     */
    protected function prepare(GdImage $image): GdImage
    {
        if (! imageistruecolor($image)) {
            imagepalettetotruecolor($image);
        }

        imagealphablending($image, false);
        imagesavealpha($image, true);

        return $image;
    }

    protected function resize(GdImage $image, int $width, int $height, bool $keepSource = false): GdImage
    {
        $canvas = imagecreatetruecolor($width, $height);
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        imagefill($canvas, 0, 0, imagecolorallocatealpha($canvas, 0, 0, 0, 127));
        imagecopyresampled($canvas, $image, 0, 0, 0, 0, $width, $height, imagesx($image), imagesy($image));

        if (! $keepSource) {
            imagedestroy($image);
        }

        return $canvas;
    }

    protected function encode(GdImage $image, string $extension): string
    {
        ob_start();

        try {
            $ok = match ($extension) {
                'jpg' => $this->encodeJpeg($image),
                'png' => imagepng($image, null, 6),
                'webp' => imagewebp($image, null, 82),
                'gif' => imagegif($image),
                'avif' => imageavif($image, null, 60),
                default => false,
            };
        } finally {
            $binary = (string) ob_get_clean();
        }

        if (! $ok || $binary === '') {
            throw MediaException::make('processing_failed');
        }

        return $binary;
    }

    protected function encodeJpeg(GdImage $image): bool
    {
        // JPEG has no alpha channel: flatten onto white.
        $canvas = imagecreatetruecolor(imagesx($image), imagesy($image));
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
        imagealphablending($canvas, true);
        imagecopy($canvas, $image, 0, 0, 0, 0, imagesx($image), imagesy($image));
        imageinterlace($canvas, true);

        $ok = imagejpeg($canvas, null, 86);
        imagedestroy($canvas);

        return $ok;
    }

    /**
     * The EXIF block is discarded on re-encode, so the orientation flag has to be applied to the pixels first.
     */
    protected function applyExifOrientation(GdImage $image, string $source): GdImage
    {
        if (! function_exists('exif_read_data')) {
            return $image;
        }

        $orientation = (int) (@exif_read_data($source)['Orientation'] ?? 1);

        $rotated = match ($orientation) {
            3, 4 => imagerotate($image, 180, 0),
            5, 6 => imagerotate($image, -90, 0),
            7, 8 => imagerotate($image, 90, 0),
            default => $image,
        };

        if (! $rotated instanceof GdImage) {
            return $image;
        }

        if (in_array($orientation, [2, 4, 5, 7], true)) {
            imageflip($rotated, IMG_FLIP_HORIZONTAL);
        }

        if ($rotated !== $image) {
            imagedestroy($image);
        }

        return $rotated;
    }

    /**
     * @param  array<int, string>  $written
     */
    protected function put(string $path, string $contents, array &$written): void
    {
        if (! $this->disk()->put($path, $contents, 'public')) {
            throw MediaException::make('write_failed');
        }

        $written[] = $path;
    }

    /**
     * Random, unguessable base path without extension: media/2027/01/<40 random chars>.
     */
    protected function newBasePath(): string
    {
        do {
            $base = 'media/'.now()->format('Y/m').'/'.Str::lower(Str::random(40));
        } while ($this->disk()->exists($base.'.jpg') || Media::query()->where('path', 'like', $base.'.%')->exists());

        return $base;
    }

    /**
     * Display name of the original file: no path, no control characters, extension aligned with the real type.
     */
    protected function cleanOriginalName(string $name, string $extension): string
    {
        $name = basename(str_replace('\\', '/', $name));
        $stem = pathinfo($name, PATHINFO_FILENAME);
        $stem = trim(preg_replace('/[^\pL\pN _.\-()]+/u', '-', $stem) ?? '', " .-\t");
        $stem = $stem === '' ? 'imagine' : Str::limit($stem, 200, '');

        return $stem.'.'.$extension;
    }

    protected function limit(?string $value): ?string
    {
        $value = trim(strip_tags((string) $value));

        return $value === '' ? null : Str::limit($value, 255, '');
    }

    protected function disk(): Filesystem
    {
        return Storage::disk(self::DISK);
    }
}
