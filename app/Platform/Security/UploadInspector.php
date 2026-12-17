<?php

namespace App\Platform\Security;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/**
 * Upload hardening shared by every module.
 *
 *   $result = app(UploadInspector::class)->inspect($request->file('photo'), 'image');
 *   if (! $result->ok) { … $result->error (Romanian) … }
 *   $path = $file->storeAs('attachments/2027', $result->safeName, 'private');
 *
 * Checks: upload validity, size cap (settings `security.upload_max_image_kb` / `security.upload_max_document_kb`),
 * extension allow-list, no executable/double extensions, real MIME type via finfo (never the client
 * supplied type), full GD re-decode for images (+ pixel cap), PDF header/trailer, and a scan of the
 * whole file for PHP / phar / HTML-script polyglot markers. The returned name is random.
 *
 * Profiles: `image` (jpg, png, webp, gif), `document` (pdf + images), `any` = document.
 * Pass ['extensions' => [...]] to narrow a profile, ['max_kb' => n] to override the cap.
 */
class UploadInspector
{
    /** extension => accepted real MIME types */
    public const TYPES = [
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png' => ['image/png'],
        'webp' => ['image/webp'],
        'gif' => ['image/gif'],
        'pdf' => ['application/pdf'],
    ];

    public const PROFILES = [
        'image' => ['jpg', 'jpeg', 'png', 'webp', 'gif'],
        'document' => ['pdf', 'jpg', 'jpeg', 'png', 'webp'],
        'any' => ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'gif'],
    ];

    /** Name segments that must never appear anywhere in a client file name ("x.php.jpg"). */
    public const DANGEROUS_SEGMENTS = [
        'php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'pht', 'phps', 'phar', 'inc', 'cgi', 'pl', 'py', 'rb', 'sh', 'bash',
        'exe', 'com', 'bat', 'cmd', 'dll', 'msi', 'js', 'mjs', 'jsp', 'asp', 'aspx', 'htaccess', 'htpasswd', 'html', 'htm', 'xhtml',
        'shtml', 'svg', 'svgz', 'xml', 'swf', 'jar', 'ini', 'user',
    ];

    /** Byte sequences (lower-case) that mark server-side code / polyglots. */
    public const MARKERS = ['<?php', '__halt_compiler', '<script', '<%@', '#!/bin/', '#!/usr/bin/'];

    public const MAX_PIXELS = 60_000_000; // decoded image cap (memory bombs)

    /**
     * @param  array{extensions?: list<string>, max_kb?: int}  $options
     */
    public function inspect(UploadedFile|string|null $file, string $profile = 'document', array $options = []): UploadResult
    {
        if ($file === null) {
            return UploadResult::fail(__('platform.upload.missing'));
        }

        if ($file instanceof UploadedFile) {
            if (! $file->isValid()) {
                return UploadResult::fail(__('platform.upload.invalid'));
            }

            $path = $file->getRealPath();
            $clientName = (string) $file->getClientOriginalName();
        } else {
            $path = $file;
            $clientName = basename($file);
        }

        if (! is_string($path) || ! is_file($path) || is_link($path)) {
            return UploadResult::fail(__('platform.upload.invalid'));
        }

        $allowed = self::PROFILES[$profile] ?? self::PROFILES['document'];

        if (! empty($options['extensions'])) {
            $allowed = array_values(array_intersect($allowed, array_map('strtolower', $options['extensions'])));
        }

        // --- name / extension -------------------------------------------------------------
        if (str_contains($clientName, "\0") || preg_match('/[\x00-\x1F\x7F\/\\\\]/', $clientName)) {
            return UploadResult::fail(__('platform.upload.bad_name'));
        }

        $segments = explode('.', strtolower(trim($clientName, ". \t")));

        if (count($segments) < 2) {
            return UploadResult::fail(__('platform.upload.extension', ['allowed' => implode(', ', $allowed)]));
        }

        $extension = (string) array_pop($segments);
        array_shift($segments); // base name

        foreach ([...$segments, $extension] as $segment) {
            if (in_array(trim($segment), self::DANGEROUS_SEGMENTS, true)) {
                return UploadResult::fail(__('platform.upload.dangerous'));
            }
        }

        if (! in_array($extension, $allowed, true) || ! isset(self::TYPES[$extension])) {
            return UploadResult::fail(__('platform.upload.extension', ['allowed' => implode(', ', $allowed)]));
        }

        // --- size --------------------------------------------------------------------------
        $size = (int) filesize($path);
        $isImageExt = $extension !== 'pdf';
        $maxKb = (int) ($options['max_kb'] ?? $this->maxKb($isImageExt));

        if ($size <= 0) {
            return UploadResult::fail(__('platform.upload.empty'));
        }

        if ($size > $maxKb * 1024) {
            return UploadResult::fail(__('platform.upload.too_large', ['max' => round($maxKb / 1024, 1)]));
        }

        // --- real content type -------------------------------------------------------------
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = (string) $finfo->file($path);

        if (! in_array($mime, self::TYPES[$extension], true)) {
            return UploadResult::fail(__('platform.upload.mime_mismatch'));
        }

        if ($this->containsMarker($path)) {
            return UploadResult::fail(__('platform.upload.dangerous'));
        }

        $width = $height = null;

        if ($mime === 'application/pdf') {
            if (! $this->looksLikePdf($path, $size)) {
                return UploadResult::fail(__('platform.upload.bad_pdf'));
            }
        } else {
            $info = @getimagesize($path);

            if ($info === false || $info[0] < 1 || $info[1] < 1) {
                return UploadResult::fail(__('platform.upload.bad_image'));
            }

            [$width, $height] = [(int) $info[0], (int) $info[1]];

            if ($width * $height > self::MAX_PIXELS) {
                return UploadResult::fail(__('platform.upload.too_many_pixels'));
            }

            if (image_type_to_mime_type($info[2]) !== $mime) {
                return UploadResult::fail(__('platform.upload.mime_mismatch'));
            }

            // Full decode: proves the file really is a complete image of the claimed type.
            if (! $this->decodes($path, $mime)) {
                return UploadResult::fail(__('platform.upload.bad_image'));
            }
        }

        $normalised = $extension === 'jpeg' ? 'jpg' : $extension;

        return new UploadResult(
            ok: true,
            mime: $mime,
            extension: $normalised,
            safeName: bin2hex(random_bytes(16)).'.'.$normalised,
            size: $size,
            width: $width,
            height: $height,
            isImage: $mime !== 'application/pdf',
        );
    }

    /**
     * Same as inspect() but throws a ValidationException (field $attribute) on rejection.
     *
     * @param  array{extensions?: list<string>, max_kb?: int}  $options
     */
    public function inspectOrFail(UploadedFile|string|null $file, string $profile = 'document', string $attribute = 'file', array $options = []): UploadResult
    {
        $result = $this->inspect($file, $profile, $options);

        if (! $result->ok) {
            throw ValidationException::withMessages([$attribute => [$result->error]]);
        }

        return $result;
    }

    public function maxKb(bool $image): int
    {
        $key = $image ? 'upload_max_image_kb' : 'upload_max_document_kb';
        $fallback = (int) config('platform.security.uploads.'.($image ? 'max_image_kb' : 'max_document_kb'), 10240);
        $value = (int) settings('security.'.$key, $fallback);

        return $value > 0 ? $value : $fallback;
    }

    protected function decodes(string $path, string $mime): bool
    {
        $loader = match ($mime) {
            'image/jpeg' => 'imagecreatefromjpeg',
            'image/png' => 'imagecreatefrompng',
            'image/webp' => 'imagecreatefromwebp',
            'image/gif' => 'imagecreatefromgif',
            default => null,
        };

        if ($loader === null || ! function_exists($loader)) {
            return false;
        }

        $previous = ini_set('gd.jpeg_ignore_warning', '0');

        try {
            $image = @$loader($path);
        } catch (\Throwable) {
            $image = false;
        } finally {
            if ($previous !== false) {
                ini_set('gd.jpeg_ignore_warning', $previous);
            }
        }

        if ($image === false) {
            return false;
        }

        imagedestroy($image);

        return true;
    }

    protected function looksLikePdf(string $path, int $size): bool
    {
        $handle = @fopen($path, 'rb');

        if ($handle === false) {
            return false;
        }

        $head = (string) fread($handle, 8);
        fseek($handle, max(0, $size - 2048));
        $tail = (string) fread($handle, 2048);
        fclose($handle);

        return preg_match('/^%PDF-\d\.\d/', $head) === 1 && str_contains($tail, '%%EOF');
    }

    protected function containsMarker(string $path): bool
    {
        $handle = @fopen($path, 'rb');

        if ($handle === false) {
            return true;
        }

        $carry = '';

        try {
            while (! feof($handle)) {
                $chunk = fread($handle, 1 << 18);

                if ($chunk === false) {
                    return true;
                }

                $haystack = strtolower($carry.$chunk);

                foreach (self::MARKERS as $marker) {
                    if (str_contains($haystack, $marker)) {
                        return true;
                    }
                }

                $carry = substr($chunk, -32);
            }
        } finally {
            fclose($handle);
        }

        return false;
    }
}
