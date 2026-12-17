<?php

namespace App\Services\Crm;

use App\Enums\UploadedVia;
use App\Models\Attachment;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Stores private files (disk `private`) as Attachment rows and produces authorised thumbnails with GD.
 */
class AttachmentService
{
    /** Upload limit in kilobytes. */
    public const MAX_KB = 15360;

    /** mime => stored extension (whitelist; the client file name is never trusted). */
    public const ALLOWED = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
        'application/pdf' => 'pdf',
        'application/msword' => 'doc',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
        'application/vnd.ms-excel' => 'xls',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
        'text/plain' => 'txt',
    ];

    /** @return array<int, string> validation rules for one uploaded file */
    public static function rules(bool $imagesOnly = false): array
    {
        $mimes = $imagesOnly
            ? array_filter(array_keys(self::ALLOWED), fn (string $mime): bool => str_starts_with($mime, 'image/'))
            : array_keys(self::ALLOWED);

        return ['file', 'max:'.self::MAX_KB, 'mimetypes:'.implode(',', $mimes)];
    }

    public function store(Model $owner, UploadedFile $file, string $category = 'other', UploadedVia $via = UploadedVia::Admin, ?User $by = null): Attachment
    {
        $mime = (string) $file->getMimeType();

        if (! isset(self::ALLOWED[$mime])) {
            throw new InvalidArgumentException(__('crm.attachments.type_not_allowed'));
        }

        $path = $this->directory($owner).'/'.Str::uuid()->toString().'.'.self::ALLOWED[$mime];
        $stream = fopen($file->getRealPath(), 'r');
        Storage::disk($this->disk())->put($path, $stream);
        if (is_resource($stream)) {
            fclose($stream);
        }

        return $this->record($owner, $path, $this->safeName($file->getClientOriginalName(), self::ALLOWED[$mime]), $mime, (int) $file->getSize(),
            hash_file('sha256', $file->getRealPath()) ?: null, $category, $via, $by);
    }

    public function storeContents(Model $owner, string $contents, string $name, string $mime, string $category = 'other', UploadedVia $via = UploadedVia::System, ?User $by = null): Attachment
    {
        $extension = self::ALLOWED[$mime] ?? 'bin';
        $path = $this->directory($owner).'/'.Str::uuid()->toString().'.'.$extension;
        Storage::disk($this->disk())->put($path, $contents);

        return $this->record($owner, $path, $this->safeName($name, $extension), $mime, strlen($contents), hash('sha256', $contents), $category, $via, $by);
    }

    public function delete(Attachment $attachment): void
    {
        // Soft delete: the file stays on the private disk until the record is purged (GDPR tooling / backups).
        $attachment->delete();
    }

    /**
     * JPEG thumbnail bytes for an image attachment (cached on the private disk), or null when it cannot be produced.
     */
    public function thumbnail(Attachment $attachment, int $size = 320): ?string
    {
        $size = max(64, min(1600, $size));

        if (! $attachment->isImage() || ! $attachment->existsOnDisk()) {
            return null;
        }

        $disk = Storage::disk($attachment->disk ?: 'private');
        $cache = 'thumbnails/'.$attachment->getKey().'-'.$size.'.jpg';

        if ($disk->exists($cache)) {
            return $disk->get($cache);
        }

        $bytes = $disk->get($attachment->path);
        $image = $bytes ? @imagecreatefromstring($bytes) : false;

        if (! $image) {
            return null;
        }

        $image = $this->applyExifOrientation($image, $disk->path($attachment->path), (string) $attachment->mime);
        $width = imagesx($image);
        $height = imagesy($image);
        $ratio = min(1, $size / max($width, $height));
        $target = imagecreatetruecolor(max(1, (int) round($width * $ratio)), max(1, (int) round($height * $ratio)));
        imagefill($target, 0, 0, imagecolorallocate($target, 255, 255, 255));
        imagecopyresampled($target, $image, 0, 0, 0, 0, imagesx($target), imagesy($target), $width, $height);

        ob_start();
        imagejpeg($target, null, 82);
        $jpeg = (string) ob_get_clean();

        $disk->put($cache, $jpeg);

        return $jpeg;
    }

    protected function applyExifOrientation(\GdImage $image, string $path, string $mime): \GdImage
    {
        if ($mime !== 'image/jpeg' || ! function_exists('exif_read_data')) {
            return $image;
        }

        $orientation = (int) (@exif_read_data($path)['Orientation'] ?? 1);
        $angle = match ($orientation) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };

        return $angle === 0 ? $image : (imagerotate($image, $angle, 0) ?: $image);
    }

    protected function record(Model $owner, string $path, string $name, string $mime, int $size, ?string $sha256, string $category, UploadedVia $via, ?User $by): Attachment
    {
        return Attachment::query()->create([
            'attachable_type' => $owner->getMorphClass(),
            'attachable_id' => $owner->getKey(),
            'disk' => $this->disk(),
            'path' => $path,
            'original_name' => $name,
            'mime' => $mime,
            'size' => $size,
            'sha256' => $sha256,
            'category' => $category,
            'uploaded_by' => $by?->getKey() ?? auth()->id(),
            'uploaded_via' => $via,
        ]);
    }

    protected function disk(): string
    {
        return (string) config('platform.disks.private', 'private');
    }

    protected function directory(Model $owner): string
    {
        return trim((string) config('platform.paths.attachments', 'attachments'), '/').'/'.$owner->getMorphClass().'/'.$owner->getKey();
    }

    protected function safeName(string $name, string $extension): string
    {
        $base = Str::limit(trim((string) preg_replace('/[^\pL\pN _.\-]+/u', '', pathinfo($name, PATHINFO_FILENAME))), 180, '');

        return ($base !== '' ? $base : 'fisier').'.'.$extension;
    }
}
