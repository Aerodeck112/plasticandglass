<?php

namespace App\Services\Forms\Uploads;

use App\Services\Forms\FormSchema;
use Illuminate\Contracts\Session\Session;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

/**
 * "Salvare temporară securizată": files are uploaded one by one as soon as the visitor picks them and wait in
 * storage/app/private/tmp-uploads/<bucket>/ until the form is submitted.
 *
 * - The bucket id is random, lives in the visitor's session and never appears in a URL.
 * - Every upload request must also carry the signed draft token printed in the form (HMAC over bucket + expiry),
 *   so a request forged from another origin or replayed with another session is refused.
 * - Files are sanitised before they are written (FileSanitizer), stored under random names and described by a
 *   JSON side-car; per-file, per-field, per-bucket count and size caps apply.
 * - `forms:purge-temp-uploads` deletes buckets older than 24 h.
 */
class TempUploadStore
{
    public const DIRECTORY = 'tmp-uploads';

    public const SESSION_KEY = 'forms.upload_bucket';

    public const MAX_BUCKET_FILES = 40;

    public const MAX_BUCKET_BYTES = 150 * 1024 * 1024;

    public const TOKEN_TTL_HOURS = 24;

    public function __construct(protected FileSanitizer $sanitizer) {}

    public function bucket(Session $session): string
    {
        $bucket = $session->get(self::SESSION_KEY);

        if (! is_string($bucket) || ! preg_match('/^[a-f0-9]{40}$/', $bucket)) {
            $bucket = bin2hex(random_bytes(20));
            $session->put(self::SESSION_KEY, $bucket);
        }

        return $bucket;
    }

    public function draftToken(Session $session): string
    {
        $bucket = $this->bucket($session);
        $expires = now()->addHours(self::TOKEN_TTL_HOURS)->getTimestamp();

        return $expires.'.'.$this->sign($bucket, $expires);
    }

    public function verifyDraftToken(Session $session, mixed $token): bool
    {
        if (! is_string($token) || ! preg_match('/^(\d{10})\.([a-f0-9]{64})$/', $token, $m)) {
            return false;
        }

        $bucket = $session->get(self::SESSION_KEY);

        return is_string($bucket)
            && (int) $m[1] >= now()->getTimestamp()
            && hash_equals($this->sign($bucket, (int) $m[1]), $m[2]);
    }

    protected function sign(string $bucket, int $expires): string
    {
        return hash_hmac('sha256', 'forms-draft|'.$bucket.'|'.$expires, (string) config('app.key'));
    }

    /**
     * @param  array<string, mixed>  $field  file field definition from the schema
     */
    public function put(Session $session, FormSchema $schema, array $field, UploadedFile $file): TempUpload
    {
        $bucket = $this->bucket($session);
        $existing = $this->all($bucket);
        $inField = $existing->filter(fn (TempUpload $u) => $u->form === $schema->key && $u->field === $field['name']);
        $maxFiles = max(1, (int) ($field['max_files'] ?? 1));

        if ($inField->count() >= $maxFiles) {
            throw new UploadRejected(trans_choice('forms.upload.too_many', $maxFiles, ['max' => $maxFiles]));
        }

        if ($existing->count() >= self::MAX_BUCKET_FILES || $existing->sum('size') >= self::MAX_BUCKET_BYTES) {
            throw new UploadRejected(__('forms.upload.bucket_full'));
        }

        $clean = $this->sanitizer->sanitize(
            $file,
            array_values(array_intersect(['image', 'pdf'], (array) ($field['accept'] ?? ['image', 'pdf']))) ?: ['image'],
            max(1, (int) ($field['max_size_mb'] ?? 10)) * 1024 * 1024,
        );

        try {
            if ($inField->contains(fn (TempUpload $u) => $u->sha256 === $clean->sha256)) {
                throw new UploadRejected(__('forms.upload.duplicate'));
            }

            $id = bin2hex(random_bytes(16));
            $directory = self::DIRECTORY.'/'.$bucket;
            $path = $directory.'/'.$id.'.'.$clean->extension;
            $disk = Storage::disk('private');

            $stream = fopen($clean->path, 'rb');
            $stored = $stream !== false && $disk->put($path, $stream);

            if (is_resource($stream)) {
                fclose($stream);
            }

            if (! $stored) {
                throw new UploadRejected(__('forms.upload.failed'));
            }

            $upload = new TempUpload($id, $schema->key, $field['name'], $path, $clean->originalName, $clean->mime, $clean->size, $clean->sha256, (int) (microtime(true) * 1000));

            $disk->put($directory.'/'.$id.'.json', (string) json_encode([
                'id' => $upload->id, 'form' => $upload->form, 'field' => $upload->field, 'path' => $upload->path, 'name' => $upload->name,
                'mime' => $upload->mime, 'size' => $upload->size, 'sha256' => $upload->sha256, 'position' => $upload->position,
            ]));

            return $upload;
        } finally {
            @unlink($clean->path);
        }
    }

    /**
     * @return Collection<int, TempUpload>
     */
    public function all(string $bucket): Collection
    {
        if (! preg_match('/^[a-f0-9]{40}$/', $bucket)) {
            return collect();
        }

        $disk = Storage::disk('private');
        $uploads = [];

        foreach ($disk->files(self::DIRECTORY.'/'.$bucket) as $file) {
            if (! str_ends_with($file, '.json')) {
                continue;
            }

            $meta = json_decode((string) $disk->get($file), true);

            if (is_array($meta) && isset($meta['id'], $meta['path']) && $disk->exists($meta['path'])) {
                $uploads[] = new TempUpload(
                    (string) $meta['id'], (string) $meta['form'], (string) $meta['field'], (string) $meta['path'], (string) $meta['name'],
                    (string) $meta['mime'], (int) $meta['size'], (string) $meta['sha256'], (int) ($meta['position'] ?? 0),
                );
            }
        }

        return collect($uploads)->sortBy('position')->values();
    }

    /**
     * Files waiting for one form (optionally one field) in the visitor's bucket.
     *
     * @return Collection<int, TempUpload>
     */
    public function for(Session $session, string $form, ?string $field = null): Collection
    {
        $bucket = $session->get(self::SESSION_KEY);

        if (! is_string($bucket)) {
            return collect();
        }

        return $this->all($bucket)
            ->filter(fn (TempUpload $u) => $u->form === $form && ($field === null || $u->field === $field))
            ->values();
    }

    public function delete(Session $session, string $form, string $id): bool
    {
        $upload = $this->for($session, $form)->firstWhere('id', $id);

        if (! $upload) {
            return false;
        }

        $this->remove($upload);

        return true;
    }

    /**
     * Persist the order chosen in the browser (ids not in the bucket are ignored).
     *
     * @param  array<int, mixed>  $ids
     */
    public function reorder(Session $session, string $form, string $field, array $ids): void
    {
        $uploads = $this->for($session, $form, $field)->keyBy('id');
        $disk = Storage::disk('private');
        $position = 0;

        foreach ($ids as $id) {
            if (is_string($id) && ($upload = $uploads->get($id))) {
                $meta = dirname($upload->path).'/'.$upload->id.'.json';
                $data = json_decode((string) $disk->get($meta), true);

                if (is_array($data)) {
                    $data['position'] = ++$position;
                    $disk->put($meta, (string) json_encode($data));
                }
            }
        }
    }

    public function remove(TempUpload $upload): void
    {
        Storage::disk('private')->delete([$upload->path, dirname($upload->path).'/'.$upload->id.'.json']);
    }

    public function clear(Session $session, string $form): void
    {
        $this->for($session, $form)->each(fn (TempUpload $u) => $this->remove($u));
    }

    /**
     * Deletes buckets (and sanitiser work files) not touched for $hours. Returns the number of deleted files.
     */
    public function purge(int $hours = 24): int
    {
        $disk = Storage::disk('private');
        $threshold = now()->subHours($hours)->getTimestamp();
        $deleted = 0;

        foreach ($disk->directories(self::DIRECTORY) as $directory) {
            $files = $disk->files($directory);
            $newest = 0;

            foreach ($files as $file) {
                $newest = max($newest, (int) $disk->lastModified($file));
            }

            if (basename($directory) === '.work') {
                foreach ($files as $file) {
                    if ((int) $disk->lastModified($file) < $threshold) {
                        $disk->delete($file);
                        $deleted++;
                    }
                }

                continue;
            }

            if ($files === [] || $newest < $threshold) {
                $deleted += count($files);
                $disk->deleteDirectory($directory);
            }
        }

        return $deleted;
    }
}
