<?php

namespace App\Filament\Resources\Cms\Components;

use App\Models\Media;
use App\Services\Media\MediaException;
use App\Services\Media\MediaManager;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/**
 * Media library picker for `*_media_id` fields: search and choose an existing image (thumbnail + name) or upload a
 * new one (the "+" button) – uploads go through MediaManager (validation, EXIF stripping, responsive variants).
 *
 * Usage: MediaPicker::make('hero_media_id')->label('Imagine principală')  (add ->multiple() for a list of ids).
 */
class MediaPicker extends Select
{
    protected ?string $uploadFolder = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this
            ->native(false)
            ->allowHtml()
            ->searchable()
            ->placeholder('Alegeți din biblioteca media…')
            ->searchPrompt('Căutați după nume, text alternativ sau dosar…')
            ->noSearchResultsMessage('Nicio imagine găsită.')
            ->options(fn (): array => self::optionsFor(Media::query()->latest('id')->limit(30)->get()))
            ->getSearchResultsUsing(fn (string $search): array => self::optionsFor(
                self::searchQuery($search)->latest('id')->limit(50)->get(),
            ))
            ->getOptionLabelUsing(function ($value): ?string {
                $media = Media::query()->find($value);

                return $media ? self::optionLabel($media) : null;
            })
            ->getOptionLabelsUsing(fn (array $values): array => self::optionsFor(Media::query()->whereIn('id', $values)->get()))
            ->rule(fn (): \Closure => function (string $attribute, mixed $value, \Closure $fail): void {
                $ids = array_filter((array) $value, fn ($id): bool => filled($id));

                if ($ids !== [] && Media::query()->whereIn('id', $ids)->count() !== count(array_unique($ids))) {
                    $fail('Imaginea selectată nu mai există în biblioteca media.');
                }
            })
            ->dehydrateStateUsing(fn ($state) => is_array($state)
                ? array_values(array_map('intval', array_filter($state, fn ($id): bool => filled($id))))
                : (filled($state) ? (int) $state : null))
            ->createOptionModalHeading('Încarcă o imagine nouă')
            ->createOptionForm(fn (): array => self::uploadForm($this->uploadFolder))
            ->createOptionUsing(fn (array $data): int => self::storeUpload($data))
            ->createOptionAction(fn (Action $action): Action => $action
                ->label('Încarcă o imagine nouă')
                ->tooltip('Încarcă o imagine nouă')
                ->visible(fn (): bool => (bool) Filament::auth()->user()?->can('media.create')));
    }

    /**
     * Default media library folder proposed for images uploaded through this picker.
     */
    public function folder(?string $folder): static
    {
        $this->uploadFolder = $folder;

        return $this;
    }

    /**
     * @return array<int, Component>
     */
    public static function uploadForm(?string $folder = null): array
    {
        return [
            FileUpload::make('file')
                ->label('Fișier imagine')
                ->required()
                ->storeFiles(false)
                ->acceptedFileTypes(array_keys(MediaManager::ALLOWED_MIMES))
                ->maxSize((int) (MediaManager::MAX_BYTES / 1024))
                ->helperText('JPG, PNG, WebP, AVIF, GIF sau SVG, cel mult 20 MB. Datele EXIF/GPS sunt eliminate, iar variantele WebP se generează automat.'),
            TextInput::make('alt')
                ->label('Text alternativ (alt)')
                ->maxLength(255)
                ->helperText('Descrieți pe scurt imaginea – ajută accesibilitatea și SEO.'),
            TextInput::make('folder')
                ->label('Dosar')
                ->default($folder)
                ->maxLength(128)
                ->datalist(fn (): array => self::folders()),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function storeUpload(array $data): int
    {
        abort_unless((bool) Filament::auth()->user()?->can('media.create'), 403);

        $file = $data['file'] ?? null;
        $file = is_array($file) ? reset($file) : $file;

        if (! $file instanceof UploadedFile) {
            throw ValidationException::withMessages(['mountedActions.0.data.file' => __('cms.media.errors.upload_failed')]);
        }

        try {
            return (int) app(MediaManager::class)
                ->store($file, $data['folder'] ?? null, Filament::auth()->id(), ['alt' => $data['alt'] ?? null])
                ->getKey();
        } catch (MediaException $exception) {
            throw ValidationException::withMessages(['mountedActions.0.data.file' => $exception->getMessage()]);
        }
    }

    /**
     * @return Builder<Media>
     */
    public static function searchQuery(string $search): Builder
    {
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim($search)).'%';

        return Media::query()->where(fn (Builder $query) => $query
            ->where('filename', 'like', $like)
            ->orWhere('alt', 'like', $like)
            ->orWhere('title', 'like', $like)
            ->orWhere('folder', 'like', $like));
    }

    /**
     * @param  Collection<int, Media>  $media
     * @return array<int, string>
     */
    public static function optionsFor(Collection $media): array
    {
        return $media->mapWithKeys(fn (Media $item): array => [$item->getKey() => self::optionLabel($item)])->all();
    }

    /**
     * Escaped HTML label: thumbnail + file name (+ folder and size).
     */
    public static function optionLabel(Media $media): string
    {
        $thumbnail = $media->isImage()
            ? '<img src="'.e(self::thumbnailUrl($media)).'" alt="" loading="lazy" style="width:2.5rem;height:2.5rem;object-fit:cover;border-radius:0.375rem;flex-shrink:0;background:#f3f4f6;">'
            : '';

        $details = array_filter([
            $media->folder,
            $media->width && $media->height ? $media->width.'×'.$media->height : null,
        ]);

        return '<span style="display:flex;align-items:center;gap:0.625rem;min-width:0;">'.$thumbnail
            .'<span style="min-width:0;overflow:hidden;text-overflow:ellipsis;">'.e($media->title ?: $media->filename)
            .($details ? ' <span style="opacity:.6;font-size:.75rem;">('.e(implode(' · ', $details)).')</span>' : '')
            .'</span></span>';
    }

    public static function thumbnailUrl(Media $media): ?string
    {
        $variants = (array) $media->variants;
        $key = collect(array_keys($variants))->filter(fn (string $key): bool => str_starts_with($key, 'webp_'))
            ->sortBy(fn (string $key): int => (int) substr($key, 5))
            ->first();

        return $key ? $media->variantUrl($key) : $media->url;
    }

    /**
     * @return array<int, string>
     */
    public static function folders(): array
    {
        return Media::query()->whereNotNull('folder')->distinct()->orderBy('folder')->pluck('folder')->all();
    }
}
