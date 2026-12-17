<?php

namespace App\Filament\Resources\Cms\MediaResource\Pages;

use App\Filament\Resources\Cms\Components\MediaPicker;
use App\Filament\Resources\Cms\MediaResource;
use App\Services\Media\MediaException;
use App\Services\Media\MediaManager;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Http\UploadedFile;

class ListMedia extends ListRecords
{
    protected static string $resource = MediaResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('upload')
                ->label('Încarcă imagini')
                ->icon('heroicon-o-arrow-up-tray')
                ->visible(fn (): bool => MediaResource::userCan('create'))
                ->modalHeading('Încarcă imagini în biblioteca media')
                ->schema([
                    FileUpload::make('files')
                        ->label('Imagini')
                        ->multiple()
                        ->required()
                        ->storeFiles(false)
                        ->maxFiles(40)
                        ->acceptedFileTypes(array_keys(MediaManager::ALLOWED_MIMES))
                        ->maxSize((int) (MediaManager::MAX_BYTES / 1024))
                        ->helperText('JPG, PNG, WebP, AVIF, GIF sau SVG – cel mult 40 de fișiere, 20 MB fiecare. Datele EXIF/GPS sunt eliminate; se generează automat variante WebP (480/768/1200/1920 px). GIF-urile animate devin statice.'),
                    TextInput::make('folder')
                        ->label('Dosar')
                        ->maxLength(128)
                        ->datalist(fn (): array => MediaPicker::folders())
                        ->helperText('Opțional, ex.: servicii/parbrize.'),
                ])
                ->action(function (array $data, MediaManager $manager): void {
                    abort_unless(MediaResource::userCan('create'), 403);

                    $stored = 0;
                    $errors = [];

                    foreach ((array) ($data['files'] ?? []) as $file) {
                        if (! $file instanceof UploadedFile) {
                            continue;
                        }

                        try {
                            $manager->store($file, $data['folder'] ?? null, Filament::auth()->id());
                            $stored++;
                        } catch (MediaException $exception) {
                            $errors[] = $file->getClientOriginalName().': '.$exception->getMessage();
                        }
                    }

                    Notification::make()
                        ->title("Imagini încărcate: {$stored}")
                        ->body($errors ? "Respinse:\n".implode("\n", $errors) : null)
                        ->color($errors ? 'warning' : 'success')
                        ->persistent((bool) $errors)
                        ->send();
                }),
        ];
    }
}
