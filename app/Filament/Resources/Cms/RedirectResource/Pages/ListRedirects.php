<?php

namespace App\Filament\Resources\Cms\RedirectResource\Pages;

use App\Filament\Resources\Cms\RedirectResource;
use App\Filament\Resources\Cms\RedirectResource\RedirectImporter;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Http\UploadedFile;

class ListRedirects extends ListRecords
{
    protected static string $resource = RedirectResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
            Action::make('importCsv')
                ->label('Importă CSV')
                ->icon('heroicon-o-arrow-up-tray')
                ->color('gray')
                ->visible(fn (): bool => RedirectResource::userCan('create') && RedirectResource::userCan('update'))
                ->modalDescription('Fișier CSV (UTF-8) cu antetul: from_path,to_url,status_code. Rândurile invalide (bucle, căi care nu sunt relative, destinații nesigure) sunt raportate și nu se importă. Redirecturile existente cu aceeași cale sunt actualizate.')
                ->schema([
                    FileUpload::make('file')
                        ->label('Fișier CSV')
                        ->required()
                        ->storeFiles(false)
                        ->acceptedFileTypes(['text/csv', 'text/plain', 'application/csv', 'application/vnd.ms-excel'])
                        ->maxSize(1024),
                ])
                ->action(function (array $data, RedirectImporter $importer): void {
                    abort_unless(RedirectResource::userCan('create') && RedirectResource::userCan('update'), 403);

                    $file = $data['file'] ?? null;
                    $file = is_array($file) ? reset($file) : $file;

                    if (! $file instanceof UploadedFile) {
                        Notification::make()->title(__('cms.redirects.errors.file_unreadable'))->danger()->send();

                        return;
                    }

                    self::report($importer->importFile($file->getRealPath()), 'csv');
                }),
            Action::make('importAuditMap')
                ->label('Importă harta de redirecturi din audit')
                ->icon('heroicon-o-map')
                ->color('gray')
                ->visible(fn (): bool => is_file(RedirectImporter::auditMapPath())
                    && RedirectResource::userCan('create') && RedirectResource::userCan('update'))
                ->requiresConfirmation()
                ->modalDescription('Se importă harta pregătită la auditul vechiului site (migration/legacy-site/URL_REDIRECT_MAP.csv sau, în lipsa ei, resources/content/redirects.csv; coloanele old_path, proposed_new_path, redirect_type). Liniile fără redirect („none”) sunt sărite; redirecturile existente cu aceeași cale veche sunt actualizate.')
                ->action(function (RedirectImporter $importer): void {
                    abort_unless(RedirectResource::userCan('create') && RedirectResource::userCan('update'), 403);

                    self::report($importer->importFile(RedirectImporter::auditMapPath()), 'audit_map');
                }),
        ];
    }

    /**
     * @param  array{created: int, updated: int, skipped: int, errors: array<int, string>}  $result
     */
    protected static function report(array $result, string $source): void
    {
        audit('redirects.imported', null, [
            'source' => $source,
            'created' => $result['created'],
            'updated' => $result['updated'],
            'skipped' => $result['skipped'],
            'errors' => count($result['errors']),
        ]);

        $errors = array_slice($result['errors'], 0, 15);

        if (count($result['errors']) > 15) {
            $errors[] = '… și încă '.(count($result['errors']) - 15).' erori.';
        }

        Notification::make()
            ->title(__('cms.redirects.import_summary', [
                'created' => $result['created'],
                'updated' => $result['updated'],
                'skipped' => $result['skipped'],
                'errors' => count($result['errors']),
            ]))
            ->body($errors ? implode("\n", $errors) : null)
            ->color($result['errors'] ? 'warning' : 'success')
            ->persistent((bool) $result['errors'])
            ->send();
    }
}
