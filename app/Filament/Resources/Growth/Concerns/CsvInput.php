<?php

namespace App\Filament\Resources\Growth\Concerns;

use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Illuminate\Http\UploadedFile;

/**
 * "Upload a CSV file or paste its content" – the pair of fields used by every import action of the module.
 * Nothing is stored: the file is read from the temporary upload and discarded.
 */
class CsvInput
{
    public const MAX_KB = 2048;

    /**
     * @return array<int, \Filament\Schemas\Components\Component>
     */
    public static function fields(string $pasteHelp): array
    {
        return [
            FileUpload::make('file')->label('Fișier CSV (UTF-8)')
                ->storeFiles(false)
                ->acceptedFileTypes(['text/csv', 'text/plain', 'application/csv', 'application/vnd.ms-excel'])
                ->maxSize(self::MAX_KB)
                ->requiredWithout('content'),
            Textarea::make('content')->label('… sau lipiți conținutul aici')->rows(6)
                ->maxLength(self::MAX_KB * 1024)
                ->helperText($pasteHelp),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function content(array $data): ?string
    {
        $file = $data['file'] ?? null;
        $file = is_array($file) ? reset($file) : $file;

        if ($file instanceof UploadedFile) {
            $content = @file_get_contents($file->getRealPath());

            return is_string($content) && trim($content) !== '' ? $content : null;
        }

        $content = $data['content'] ?? null;

        return is_string($content) && trim($content) !== '' ? $content : null;
    }
}
