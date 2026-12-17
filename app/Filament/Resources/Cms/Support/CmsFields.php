<?php

namespace App\Filament\Resources\Cms\Support;

use App\Filament\Resources\Cms\Components\MediaPicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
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

    /** Icon sprite names of the public site (docs/internal/HOME_SECTIONS_CONTRACT.md). */
    /** Romanian labels for the icons of the site sprite (names without a label are listed under their own name). */
    public const ICONS = [
        'windshield' => 'Parbriz', 'glass' => 'Geam', 'bumper' => 'Bară de protecție', 'bodywork' => 'Caroserie',
        'paint' => 'Vopsitorie', 'polish' => 'Polish', 'plastic' => 'Plastic', 'weld' => 'Sudură', 'sand' => 'Șlefuire',
        'uv' => 'Lampă UV', 'drop' => 'Picătură', 'layers' => 'Straturi', 'diagnostic' => 'Diagnoză', 'gauge' => 'Indicator',
        'tools' => 'Unelte', 'claim' => 'Dosar de daună', 'document' => 'Document', 'camera' => 'Aparat foto',
        'calendar' => 'Calendar', 'clock' => 'Ceas', 'check' => 'Bifă', 'shield' => 'Scut', 'handshake' => 'Strângere de mână',
        'fleet' => 'Flotă', 'car' => 'Autoturism', 'van' => 'Autoutilitară', 'building' => 'Clădire', 'route' => 'Traseu',
        'user' => 'Persoană', 'phone' => 'Telefon', 'mail' => 'E-mail', 'whatsapp' => 'WhatsApp', 'pin' => 'Locație',
        'marker' => 'Marcaj pe hartă', 'info' => 'Informație', 'search' => 'Căutare',
    ];

    /** Sprite symbols that are interface controls, not content icons. */
    public const ICONS_HIDDEN = [
        'arrow-left', 'arrow-right', 'chevron-down', 'chevron-right', 'close', 'expand', 'external', 'menu', 'pause', 'play',
        'plus', 'replay', 'facebook', 'instagram', 'tiktok', 'youtube',
    ];

    /**
     * Icons an editor can pick: the symbols of the public sprite (public/img/site/icons.svg) when it is present,
     * otherwise the labelled list above.
     *
     * @return array<string, string>
     */
    public static function iconOptions(): array
    {
        static $options = null;

        if ($options !== null) {
            return $options;
        }

        $sprite = public_path('img/site/icons.svg');
        $names = [];

        if (is_file($sprite) && preg_match_all('/<symbol[^>]*\sid="([a-z0-9\-]+)"/i', (string) file_get_contents($sprite), $matches)) {
            $names = array_values(array_diff($matches[1], self::ICONS_HIDDEN));
        }

        if ($names === []) {
            return $options = self::ICONS;
        }

        $options = [];

        foreach ($names as $name) {
            $options[$name] = self::ICONS[$name] ?? $name;
        }

        asort($options, SORT_LOCALE_STRING);

        return $options;
    }

    public static function icon(string $name = 'icon'): Select
    {
        return Select::make($name)
            ->label('Pictogramă')
            // A value saved earlier that is no longer in the sprite stays selectable (the site falls back to a neutral marker).
            ->options(fn (?string $state): array => self::iconOptions() + (filled($state) ? [$state => self::ICONS[$state] ?? $state] : []))
            ->rule('regex:/^[a-z0-9\-]{1,40}$/')
            ->placeholder('Fără pictogramă')
            ->native(false);
    }

    /**
     * Link field: absolute http(s) URL, site-relative path, anchor, tel: or mailto:.
     */
    public static function link(string $name, string $label): TextInput
    {
        return TextInput::make($name)
            ->label($label)
            ->maxLength(500)
            ->rule('regex:/^(https?:\/\/|\/|#|tel:|mailto:)[^\s]*$/i')
            ->validationMessages(['regex' => 'Introduceți un URL complet (https://…), o cale care începe cu „/”, o ancoră (#…), tel: sau mailto:.']);
    }

    /**
     * Repeater of {title, text, icon} items (plain text), the shape used by home sections and page blocks.
     */
    public static function items(string $name = 'items', string $label = 'Elemente'): Repeater
    {
        return Repeater::make($name)
            ->label($label)
            ->addActionLabel('Adaugă element')
            ->collapsible()
            ->defaultItems(0)
            ->itemLabel(fn (array $state): ?string => $state['title'] ?? null)
            ->columns(2)
            ->schema([
                TextInput::make('title')->label('Titlu')->required()->maxLength(255),
                self::icon(),
                Textarea::make('text')->label('Text')->rows(2)->maxLength(1000)->columnSpanFull(),
            ]);
    }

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
     * @return array<int, Component>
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
