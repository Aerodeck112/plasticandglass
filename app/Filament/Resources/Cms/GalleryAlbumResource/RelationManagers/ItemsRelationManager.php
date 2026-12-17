<?php

namespace App\Filament\Resources\Cms\GalleryAlbumResource\RelationManagers;

use App\Filament\Resources\Cms\CmsRelationManager;
use App\Filament\Resources\Cms\Components\MediaPicker;
use App\Filament\Resources\Cms\Support\CmsTable;
use App\Models\GalleryItem;
use App\Services\Media\MediaException;
use App\Services\Media\MediaManager;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;

/**
 * Photos of an album: bulk upload, add from the media library, captions and drag & drop ordering.
 */
class ItemsRelationManager extends CmsRelationManager
{
    protected static string $permissionModule = 'gallery';

    protected static string $relationship = 'items';

    protected static ?string $title = 'Imaginile albumului';

    public function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            TextInput::make('caption')->label('Legendă')->maxLength(500),
        ]);
    }

    protected function nextSortOrder(): int
    {
        return (int) GalleryItem::query()->where('album_id', $this->getOwnerRecord()->getKey())->max('sort_order') + 1;
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('media'))
            ->columns([
                CmsTable::thumbnail('media')->imageSize(72),
                TextColumn::make('media.filename')->label('Fișier')->searchable()->wrap(),
                TextColumn::make('caption')->label('Legendă')->placeholder('—')->wrap(),
                TextColumn::make('sort_order')->label('Ordine')->numeric(),
            ])
            ->defaultSort('sort_order')
            ->reorderable('sort_order')
            ->headerActions([
                Action::make('bulkUpload')
                    ->label('Încarcă imagini')
                    ->icon('heroicon-o-arrow-up-tray')
                    ->visible(fn (): bool => static::userCan('update') && static::userCan('create', 'media'))
                    ->schema([
                        FileUpload::make('files')
                            ->label('Imagini')
                            ->multiple()
                            ->required()
                            ->storeFiles(false)
                            ->maxFiles(40)
                            ->acceptedFileTypes(array_keys(MediaManager::ALLOWED_MIMES))
                            ->maxSize((int) (MediaManager::MAX_BYTES / 1024))
                            ->helperText('Puteți selecta mai multe fișiere deodată (cel mult 40, 20 MB fiecare).'),
                    ])
                    ->action(function (array $data, MediaManager $manager): void {
                        abort_unless(static::userCan('update') && static::userCan('create', 'media'), 403);

                        $album = $this->getOwnerRecord();
                        $order = $this->nextSortOrder();
                        $stored = 0;
                        $errors = [];

                        foreach ((array) ($data['files'] ?? []) as $file) {
                            if (! $file instanceof UploadedFile) {
                                continue;
                            }

                            try {
                                $media = $manager->store($file, 'galerie/'.$album->slug, Filament::auth()->id());
                                GalleryItem::query()->create(['album_id' => $album->getKey(), 'media_id' => $media->getKey(), 'sort_order' => $order++]);
                                $stored++;
                            } catch (MediaException $exception) {
                                $errors[] = $file->getClientOriginalName().': '.$exception->getMessage();
                            }
                        }

                        Notification::make()
                            ->title("Imagini adăugate: {$stored}")
                            ->body($errors ? "Respinse:\n".implode("\n", $errors) : null)
                            ->color($errors ? 'warning' : 'success')
                            ->send();
                    }),
                Action::make('addFromLibrary')
                    ->label('Adaugă din biblioteca media')
                    ->icon('heroicon-o-rectangle-stack')
                    ->color('gray')
                    ->visible(fn (): bool => static::userCan('update'))
                    ->schema([
                        MediaPicker::make('media_ids')->label('Imagini')->multiple()->required(),
                    ])
                    ->action(function (array $data): void {
                        abort_unless(static::userCan('update'), 403);

                        $album = $this->getOwnerRecord();
                        $order = $this->nextSortOrder();
                        $existing = GalleryItem::query()->where('album_id', $album->getKey())->pluck('media_id')->all();

                        foreach (array_diff((array) $data['media_ids'], $existing) as $mediaId) {
                            GalleryItem::query()->create(['album_id' => $album->getKey(), 'media_id' => (int) $mediaId, 'sort_order' => $order++]);
                        }
                    }),
            ])
            ->recordActions([
                EditAction::make()->label('Legendă'),
                DeleteAction::make()
                    ->label('Scoate din album')
                    ->modalHeading('Scoate imaginea din album')
                    ->modalDescription('Imaginea rămâne în biblioteca media.'),
            ])
            ->toolbarActions([BulkActionGroup::make([DeleteBulkAction::make()->label('Scoate din album')])]);
    }
}
