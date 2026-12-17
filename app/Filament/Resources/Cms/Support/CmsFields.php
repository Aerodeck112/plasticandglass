<?php

namespace App\Filament\Resources\Cms\Support;

use App\Filament\Resources\Cms\Components\MediaPicker;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;

/**
 * Form building blocks shared by the CMS resources (title + slug pair, rich text body, SEO tab).
 */
class CmsFields
{
    public const ROBOTS_OPTIONS = [
        'index,follow' => 'Indexare permisă (index, follow)',
        'noindex,follow' => 'Fără indexare, urmărește linkurile (noindex, follow)',
        'noindex,nofollow' => 'Fără indexare și fără urmărire (noindex, nofollow)',
        'index,nofollow' => 'Indexare, fără urmărirea linkurilor (index, nofollow)',
    ];

    /**
     * Title field that proposes the slug while the slug is still empty or was derived from the previous title.
     */
    public static function title(string $name = 'title', string $label = 'Titlu', string $slugField = 'slug'): TextInput
    {
        return TextInput::make($name)
            ->label($label)
            ->required()
            ->maxLength(255)
            ->live(onBlur: true)
            ->afterStateUpdated(function (Get $get, Set $set, ?string $state, ?string $old, string $operation) use ($slugField): void {
                // The URL of an existing record never changes behind the editor's back.
                if ($operation !== 'create') {
                    return;
                }

                $current = (string) $get($slugField);

                if ($current === '' || $current === Slugger::slugify($old)) {
                    $set($slugField, Slugger::slugify($state));
                }
            });
    }

    /**
     * Slug field. Left empty it is generated from the title (Romanian diacritics are transliterated) and made unique.
     */
    public static function slug(string $name = 'slug'): TextInput
    {
        return TextInput::make($name)
            ->label('Slug (adresa URL)')
            ->maxLength(180)
            ->unique(ignoreRecord: true)
            ->dehydrateStateUsing(fn (?string $state): ?string => filled($state) ? Slugger::slugify($state) : null)
            ->helperText('Doar litere mici, cifre și cratime. Dacă rămâne gol, se generează automat din titlu (fără diacritice).');
    }

    /**
     * Rich text editor. The HTML is sanitised on save (allow-list, see App\Services\Media\HtmlSanitizer).
     */
    public static function richText(string $name = 'body', string $label = 'Conținut'): RichEditor
    {
        return RichEditor::make($name)
            ->label($label)
            ->toolbarButtons([
                ['bold', 'italic', 'underline', 'strike', 'subscript', 'superscript', 'link'],
                ['h2', 'h3', 'h4', 'alignStart', 'alignCenter', 'alignEnd'],
                ['blockquote', 'bulletList', 'orderedList', 'horizontalRule'],
                ['table'],
                ['undo', 'redo'],
            ])
            ->helperText('Conținutul este curățat automat la salvare: scripturile, stilurile și atributele nesigure sunt eliminate.')
            ->columnSpanFull();
    }

    /**
     * "SEO" tab for models using HasSeo (meta_title, meta_description, canonical_url, robots, og_image_media_id).
     */
    public static function seoTab(): Tab
    {
        return Tab::make('SEO')
            ->icon('heroicon-o-magnifying-glass')
            ->schema(self::seoFields());
    }

    /**
     * @return array<int, \Filament\Schemas\Components\Component>
     */
    public static function seoFields(bool $withImage = true): array
    {
        return array_values(array_filter([
            TextInput::make('meta_title')
                ->label('Titlu SEO (meta title)')
                ->maxLength(255)
                ->live(debounce: 600)
                ->hint(fn (?string $state): string => mb_strlen((string) $state).' / 60 caractere')
                ->hintColor(fn (?string $state): string => self::lengthColor(mb_strlen((string) $state), 30, 60))
                ->helperText('Recomandat 50–60 de caractere. Dacă rămâne gol se folosește titlul.'),
            Textarea::make('meta_description')
                ->label('Descriere SEO (meta description)')
                ->rows(3)
                ->maxLength(500)
                ->live(debounce: 600)
                ->hint(fn (?string $state): string => mb_strlen((string) $state).' / 160 caractere')
                ->hintColor(fn (?string $state): string => self::lengthColor(mb_strlen((string) $state), 70, 160))
                ->helperText('Recomandat 120–160 de caractere. Dacă rămâne goală se folosește rezumatul.'),
            TextInput::make('canonical_url')
                ->label('URL canonic')
                ->maxLength(500)
                ->rule('regex:/^(https?:\/\/|\/)[^\s]*$/i')
                ->validationMessages(['regex' => 'Introduceți un URL complet (https://…) sau o cale care începe cu „/”.'])
                ->helperText('Completați doar dacă pagina trebuie să indice altă adresă ca sursă principală.'),
            Select::make('robots')
                ->label('Indexare (robots)')
                ->options(self::ROBOTS_OPTIONS)
                ->placeholder('Implicit (setarea globală a site-ului)'),
            $withImage
                ? MediaPicker::make('og_image_media_id')
                    ->label('Imagine pentru rețele sociale (Open Graph)')
                    ->helperText('Recomandat 1200 × 630 px. Dacă lipsește se folosește imaginea implicită din setările SEO.')
                : null,
        ]));
    }

    public static function lengthColor(int $length, int $min, int $max): string
    {
        return match (true) {
            $length === 0 => 'gray',
            $length < $min, $length > $max => 'warning',
            default => 'success',
        };
    }
}
