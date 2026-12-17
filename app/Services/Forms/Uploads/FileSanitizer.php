<?php

namespace App\Services\Forms\Uploads;

use App\Platform\Security\UploadInspector;
use Illuminate\Http\UploadedFile;

/**
 * Upload gate shared by the public forms and the client portal.
 *
 * 1. Validation by App\Platform\Security\UploadInspector when present (extension allow-list, real MIME via finfo,
 *    full GD decode, PDF header/trailer, polyglot markers), otherwise by the equivalent checks below.
 * 2. Images are ALWAYS re-encoded with GD (EXIF orientation applied first, max 2560 px) so EXIF/GPS metadata and
 *    any appended payload are dropped. PDFs cannot be re-encoded: they are checked for active content and kept.
 * 3. The client file name is only kept as a sanitised label; storage names are random.
 */
class FileSanitizer
{
    public const MAX_EDGE = 2560;

    public const MAX_PIXELS = 40_000_000;

    public const MIMES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'application/pdf' => 'pdf',
    ];

    /** PDF name objects that start code / external programs. */
    public const PDF_ACTIVE_CONTENT = ['/JavaScript', '/JS ', '/JS(', '/JS<', '/Launch', '/EmbeddedFile', '/RichMedia', '/XFA'];

    /**
     * @param  array<int, string>  $kinds  'image' and/or 'pdf'
     */
    public function sanitize(UploadedFile $file, array $kinds = ['image', 'pdf'], int $maxBytes = 10 * 1024 * 1024): SanitizedFile
    {
        if (! $file->isValid()) {
            throw new UploadRejected($file->getError() === UPLOAD_ERR_INI_SIZE || $file->getError() === UPLOAD_ERR_FORM_SIZE
                ? __('forms.upload.too_large', ['max' => (int) round($maxBytes / 1048576)])
                : __('forms.upload.failed'));
        }

        $path = (string) $file->getRealPath();
        $size = (int) @filesize($path);

        if ($size <= 0) {
            throw new UploadRejected(__('forms.upload.empty'));
        }

        if ($size > $maxBytes) {
            throw new UploadRejected(__('forms.upload.too_large', ['max' => (int) round($maxBytes / 1048576)]));
        }

        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($path);
        $extension = self::MIMES[$mime] ?? null;
        $kind = $mime === 'application/pdf' ? 'pdf' : 'image';

        if ($extension === null || ! in_array($kind, $kinds, true)) {
            throw new UploadRejected(__('forms.upload.type', ['types' => $this->describeKinds($kinds)]));
        }

        $this->platformInspection($file, $kind, $extension, $maxBytes);

        return $kind === 'pdf'
            ? $this->pdf($file, $path, $size)
            : $this->image($file, $path, $mime);
    }

    /**
     * @param  array<int, string>  $kinds
     */
    public function describeKinds(array $kinds): string
    {
        return implode(', ', array_merge(in_array('image', $kinds, true) ? ['JPG', 'PNG', 'WebP'] : [], in_array('pdf', $kinds, true) ? ['PDF'] : []));
    }

    /**
     * Second opinion from the Platform inspector. The client extension is replaced by the detected one so a phone
     * camera name such as "IMG_1234.HEIC.jpg" or "image" cannot fail a file whose content is fine.
     */
    protected function platformInspection(UploadedFile $file, string $kind, string $extension, int $maxBytes): void
    {
        if (! class_exists(UploadInspector::class)) {
            return;
        }

        $probe = new UploadedFile((string) $file->getRealPath(), 'upload.'.$extension, null, null, true);
        $result = app(UploadInspector::class)->inspect($probe, $kind === 'pdf' ? 'document' : 'image', [
            'extensions' => [$extension],
            'max_kb' => (int) ceil($maxBytes / 1024),
        ]);

        if (! $result->ok) {
            throw new UploadRejected((string) ($result->error ?: __('forms.upload.failed')));
        }
    }

    protected function pdf(UploadedFile $file, string $path, int $size): SanitizedFile
    {
        $handle = @fopen($path, 'rb');

        if ($handle === false) {
            throw new UploadRejected(__('forms.upload.failed'));
        }

        $head = (string) fread($handle, 1024);
        fseek($handle, max(0, $size - 2048));
        $tail = (string) fread($handle, 2048);
        rewind($handle);

        if (! preg_match('/^%PDF-\d\.\d/', $head) || ! str_contains($tail, '%%EOF')) {
            fclose($handle);

            throw new UploadRejected(__('forms.upload.bad_pdf'));
        }

        $carry = '';

        while (! feof($handle)) {
            $chunk = (string) fread($handle, 1 << 18);
            $haystack = $carry.$chunk;

            foreach (self::PDF_ACTIVE_CONTENT as $needle) {
                if (str_contains($haystack, $needle)) {
                    fclose($handle);

                    throw new UploadRejected(__('forms.upload.active_pdf'));
                }
            }

            foreach (['<?php', '<script', '__HALT_COMPILER'] as $needle) {
                if (stripos($haystack, $needle) !== false) {
                    fclose($handle);

                    throw new UploadRejected(__('forms.upload.bad_pdf'));
                }
            }

            $carry = substr($chunk, -16);
        }

        fclose($handle);

        $clean = $this->tempPath('pdf');

        if (! @copy($path, $clean)) {
            throw new UploadRejected(__('forms.upload.failed'));
        }

        return new SanitizedFile($clean, 'application/pdf', 'pdf', $size, (string) hash_file('sha256', $clean), $this->label($file, 'pdf'), false);
    }

    protected function image(UploadedFile $file, string $path, string $mime): SanitizedFile
    {
        $info = @getimagesize($path);

        if ($info === false || $info[0] < 1 || $info[1] < 1 || image_type_to_mime_type($info[2]) !== $mime) {
            throw new UploadRejected(__('forms.upload.bad_image'));
        }

        if ($info[0] * $info[1] > self::MAX_PIXELS) {
            throw new UploadRejected(__('forms.upload.too_many_pixels'));
        }

        $loader = match ($mime) {
            'image/jpeg' => 'imagecreatefromjpeg',
            'image/png' => 'imagecreatefrompng',
            'image/webp' => 'imagecreatefromwebp',
        };

        try {
            $image = function_exists($loader) ? @$loader($path) : false;
        } catch (\Throwable) {
            $image = false;
        }

        if (! $image instanceof \GdImage) {
            throw new UploadRejected(__('forms.upload.bad_image'));
        }

        if ($mime === 'image/jpeg') {
            $image = $this->applyOrientation($image, $path);
        }

        $width = imagesx($image);
        $height = imagesy($image);
        $scale = min(1, self::MAX_EDGE / max($width, $height));

        if ($scale < 1) {
            $scaled = imagescale($image, max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale)), IMG_BICUBIC);

            if ($scaled instanceof \GdImage) {
                imagedestroy($image);
                $image = $scaled;
                [$width, $height] = [imagesx($image), imagesy($image)];
            }
        }

        // JPEG and WebP photos become JPEG; PNG stays PNG (screenshots, transparency). Both writers emit pixels only.
        $extension = $mime === 'image/png' ? 'png' : 'jpg';
        $clean = $this->tempPath($extension);

        if ($extension === 'png') {
            imagepalettetotruecolor($image);
            imagesavealpha($image, true);
            $written = imagepng($image, $clean, 6);
        } else {
            $canvas = imagecreatetruecolor($width, $height);
            imagefill($canvas, 0, 0, (int) imagecolorallocate($canvas, 255, 255, 255));
            imagecopy($canvas, $image, 0, 0, 0, 0, $width, $height);
            imageinterlace($canvas, true);
            $written = imagejpeg($canvas, $clean, 85);
            imagedestroy($canvas);
        }

        imagedestroy($image);

        if (! $written || ! is_file($clean)) {
            throw new UploadRejected(__('forms.upload.failed'));
        }

        return new SanitizedFile(
            $clean,
            $extension === 'png' ? 'image/png' : 'image/jpeg',
            $extension,
            (int) filesize($clean),
            (string) hash_file('sha256', $clean),
            $this->label($file, $extension),
            true,
            $width,
            $height,
        );
    }

    protected function applyOrientation(\GdImage $image, string $path): \GdImage
    {
        if (! function_exists('exif_read_data')) {
            return $image;
        }

        try {
            $orientation = (int) ((@exif_read_data($path) ?: [])['Orientation'] ?? 1);
        } catch (\Throwable) {
            $orientation = 1;
        }

        if (in_array($orientation, [2, 4, 5, 7], true)) {
            imageflip($image, $orientation === 4 ? IMG_FLIP_VERTICAL : IMG_FLIP_HORIZONTAL);
        }

        $angle = match ($orientation) {
            3 => 180,
            5, 6 => -90,
            7, 8 => 90,
            default => 0,
        };

        if ($angle !== 0) {
            $rotated = imagerotate($image, $angle, 0);

            if ($rotated instanceof \GdImage) {
                imagedestroy($image);

                return $rotated;
            }
        }

        return $image;
    }

    /** Display name only: path parts and unusual characters are removed and the extension is the detected one. */
    protected function label(UploadedFile $file, string $extension): string
    {
        $name = pathinfo(str_replace('\\', '/', (string) $file->getClientOriginalName()), PATHINFO_FILENAME);
        $name = (string) preg_replace('/[^\pL\pN _.()-]+/u', '', $name);
        $name = trim((string) preg_replace('/\.+/', '.', $name), " .\t");
        $name = mb_substr($name === '' ? 'fisier' : $name, 0, 80);

        return $name.'.'.$extension;
    }

    protected function tempPath(string $extension): string
    {
        $directory = storage_path('app/private/tmp-uploads/.work');

        if (! is_dir($directory)) {
            @mkdir($directory, 0700, true);
        }

        return $directory.'/'.bin2hex(random_bytes(16)).'.'.$extension;
    }
}
