<?php

namespace App\Filament\Resources\Cms;

use App\Filament\Resources\Cms\Components\MediaPicker;
use App\Models\Media;
use App\Services\Media\MediaManager;
use App\Services\Media\MediaUsage;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\Layout\Stack;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;

/**
 * Media library: grid of images with folders, search, alt/title editing, bulk upload and usage-aware deletion.
 */
class MediaResource extends CmsResource
{
    protected static ?string $model = Media::class;

    protected static string $permissionModule = 'media';

    protected static ?string $slug = 'cms/media';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-photo';

    protected static ?int $navigationSort = 5;

    protected static ?string $recordTitleAttribute = 'filename';

    protected static ?string $modelLabel = 'fișier media';

    protected static ?string $pluralModelLabel = 'fișiere media';

    protected static ?string $navigationLabel = 'Bibliotecă media';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            TextInput::make('alt')
                ->label('Text alternativ (alt)')
                ->maxLength(255)
                ->helperText('Descrierea imaginii pentru cititoare de ecran și motoare de căutare.'),
            TextInput::make('title')->label('Titlu')->maxLength(255),
            TextInput::make('folder')
                ->label('Dosar')
                ->maxLength(128)
                ->datalist(fn (): array => MediaPicker::folders())
                ->dehydrateStateUsing(fn (?string $state): ?string => MediaManager::normalizeFolder($state))
                ->helperText('Ex.: servicii/parbrize. Dosarele sunt doar o etichetă de organizare; adresa fișierului nu se schimbă.'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Stack::make([
                    ImageColumn::make('preview')
                        ->getStateUsing(fn (Media $record): ?string => MediaPicker::thumbnailUrl($record))
                        ->imageHeight(150)
                        ->extraImgAttributes(fn (Media $record): array => [
                            'alt' => (string) $record->alt,
                            'loading' => 'lazy',
                            'style' => 'width:100%;object-fit:contain;border-radius:0.5rem;background:#f3f4f6;',
                        ]),
                    TextColumn::make('filename')
                        ->weight(FontWeight::Medium)
                        ->searchable(['filename', 'alt', 'title'])
                        ->limit(40)
                        ->tooltip(fn (Media $record): string => $record->filename),
                    TextColumn::make('details')
                        ->color('gray')
                        ->size('xs')
                        ->getStateUsing(fn (Media $record): string => implode(' · ', array_filter([
                            $record->width && $record->height ? $record->width.'×'.$record->height : null,
                            number_format($record->size / 1024, 0, ',', '.').' KB',
                            $record->folder ? '📁 '.$record->folder : null,
                        ]))),
                    TextColumn::make('alt')
                        ->color(fn (?string $state): string => filled($state) ? 'gray' : 'warning')
                        ->size('xs')
                        ->limit(60)
                        ->getStateUsing(fn (Media $record): string => filled($record->alt) ? 'alt: '.$record->alt : 'Lipsește textul alternativ'),
                ])->space(2),
            ])
            ->contentGrid(['sm' => 2, 'md' => 3, 'xl' => 5])
            ->defaultSort('id', 'desc')
            ->paginated([20, 40, 80])
            ->filters([
                SelectFilter::make('folder')
                    ->label('Dosar')
                    ->options(fn (): array => array_combine(MediaPicker::folders(), MediaPicker::folders())),
                SelectFilter::make('missing_alt')
                    ->label('Text alternativ')
                    ->options(['missing' => 'Fără text alternativ', 'present' => 'Cu text alternativ'])
                    ->query(fn ($query, array $data) => match ($data['value'] ?? null) {
                        'missing' => $query->where(fn ($q) => $q->whereNull('alt')->orWhere('alt', '')),
                        'present' => $query->whereNotNull('alt')->where('alt', '!=', ''),
                        default => $query,
                    }),
                SelectFilter::make('mime')->label('Tip')->options([
                    'image/jpeg' => 'JPEG', 'image/png' => 'PNG', 'image/webp' => 'WebP', 'image/avif' => 'AVIF', 'image/gif' => 'GIF', 'image/svg+xml' => 'SVG',
                ]),
            ])
            ->recordActions([
                EditAction::make()->label('Detalii')->modalHeading('Detalii imagine'),
                Action::make('open')
                    ->label('Deschide')
                    ->icon('heroicon-o-arrow-top-right-on-square')
                    ->color('gray')
                    ->url(fn (Media $record): ?string => $record->url, shouldOpenInNewTab: true),
                Action::make('delete')
                    ->label('Șterge')
                    ->icon('heroicon-o-trash')
                    ->color('danger')
                    ->visible(fn (): bool => self::userCan('delete'))
                    ->requiresConfirmation()
                    ->modalHeading('Șterge imaginea')
                    ->modalDescription(function (Media $record): HtmlString {
                        $usages = app(MediaUsage::class)->for($record);

                        if ($usages === []) {
                            return new HtmlString('Imaginea nu este folosită nicăieri. Fișierul și variantele lui vor fi șterse definitiv.');
                        }

                        return new HtmlString(
                            '<strong>Atenție: imaginea este folosită în '.count($usages).' loc(uri):</strong><br>'
                            .implode('<br>', array_map('e', $usages))
                            .'<br><br>Dacă o ștergeți, aceste locuri vor rămâne fără imagine (pozele din albume dispar din album).'
                        );
                    })
                    ->modalSubmitActionLabel('Șterge definitiv')
                    ->action(function (Media $record, MediaManager $manager): void {
                        abort_unless(self::userCan('delete'), 403);

                        $manager->delete($record);
                        Notification::make()->title('Imaginea a fost ștearsă.')->success()->send();
                    }),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('moveToFolder')
                        ->label('Mută în dosar')
                        ->icon('heroicon-o-folder')
                        ->visible(fn (): bool => self::userCan('update'))
                        ->schema([
                            TextInput::make('folder')->label('Dosar')->maxLength(128)->datalist(fn (): array => MediaPicker::folders())
                                ->helperText('Lăsați gol pentru a scoate imaginile din orice dosar.'),
                        ])
                        ->action(function (Collection $records, array $data): void {
                            abort_unless(self::userCan('update'), 403);

                            $folder = MediaManager::normalizeFolder($data['folder'] ?? null);
                            $records->each(fn (Media $media) => $media->update(['folder' => $folder]));
                        })
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('deleteUnused')
                        ->label('Șterge (doar cele nefolosite)')
                        ->icon('heroicon-o-trash')
                        ->color('danger')
                        ->visible(fn (): bool => self::userCan('delete'))
                        ->requiresConfirmation()
                        ->modalDescription('Imaginile folosite pe site sunt păstrate; se șterg definitiv doar cele nefolosite.')
                        ->action(function (Collection $records, MediaManager $manager, MediaUsage $usage): void {
                            abort_unless(self::userCan('delete'), 403);

                            $deleted = 0;
                            $kept = 0;

                            foreach ($records as $media) {
                                if ($usage->isUsed($media)) {
                                    $kept++;

                                    continue;
                                }

                                $manager->delete($media);
                                $deleted++;
                            }

                            Notification::make()
                                ->title("Șterse: {$deleted}. Păstrate (folosite pe site): {$kept}.")
                                ->color($kept ? 'warning' : 'success')
                                ->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                ]),
            ]);
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['filename', 'alt', 'title'];
    }

    public static function getGlobalSearchResultUrl(Model $record): ?string
    {
        return self::getUrl('index', ['search' => $record->filename]);
    }

    public static function getPages(): array
    {
        return [
            'index' => MediaResource\Pages\ListMedia::route('/'),
        ];
    }
}
