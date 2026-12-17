<?php

namespace App\Filament\Pages\System\Settings;

use App\Models\Media;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;

/**
 * Sistem → Setări → Site: identity (logo / favicon from the media library), language, header CTA, footer, maintenance text.
 */
class SiteSettings extends SettingsPage
{
    protected static ?string $navigationLabel = 'Site';

    protected static ?string $title = 'Setări – Site';

    protected static ?string $slug = 'system/settings/site';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-globe-alt';

    public const LANGUAGES = ['ro' => 'Română'];

    public static function group(): string
    {
        return 'site';
    }

    public static function keys(): array
    {
        return [
            'logo_media_id' => null,
            'favicon_media_id' => null,
            'tagline' => null,
            'brand_color' => null,
            'default_language' => 'ro',
            'header_cta_label' => null,
            'header_cta_url' => null,
            'footer_text' => null,
            'maintenance_message' => null,
            'allow_html_embeds' => false,
        ];
    }

    public static function casts(): array
    {
        return ['logo_media_id' => 'int', 'favicon_media_id' => 'int', 'allow_html_embeds' => 'bool'];
    }

    protected function fields(): array
    {
        $media = fn (string $name, string $label): Select => Select::make($name)->label($label)
            ->searchable()
            ->getSearchResultsUsing(fn (string $search): array => Media::query()
                ->where('mime', 'like', 'image/%')
                ->where(fn ($q) => $q->where('filename', 'like', "%{$search}%")->orWhere('title', 'like', "%{$search}%")->orWhere('alt', 'like', "%{$search}%"))
                ->latest('id')->limit(30)->get()
                ->mapWithKeys(fn (Media $m): array => [$m->id => self::mediaLabel($m)])->all())
            ->getOptionLabelUsing(fn ($value): ?string => ($m = Media::query()->find($value)) ? self::mediaLabel($m) : null)
            ->options(fn (): array => Media::query()->where('mime', 'like', 'image/%')->latest('id')->limit(30)->get()
                ->mapWithKeys(fn (Media $m): array => [$m->id => self::mediaLabel($m)])->all())
            ->exists(Media::class, 'id')
            ->helperText('Alegeți o imagine din Conținut → Bibliotecă media.');

        return [
            Section::make('Identitate vizuală')->columns(2)->schema([
                $media('logo_media_id', 'Logo'),
                $media('favicon_media_id', 'Favicon'),
                TextInput::make('tagline')->label('Slogan')->maxLength(255)->columnSpanFull(),
                ColorPicker::make('brand_color')->label('Culoare de accent')->regex('/^#[0-9A-Fa-f]{6}$/')
                    ->validationMessages(['regex' => 'Culoarea trebuie să fie în format hexazecimal, ex. #C8102E.'])
                    ->helperText('Folosită în e-mailuri și pe site. Lăsați gol pentru culoarea implicită.'),
                Select::make('default_language')->label('Limba implicită')->options(self::LANGUAGES)->selectablePlaceholder(false),
            ]),
            Section::make('Antet și subsol')->columns(2)->schema([
                TextInput::make('header_cta_label')->label('Buton antet – text')->maxLength(60)->requiredWith('header_cta_url'),
                TextInput::make('header_cta_url')->label('Buton antet – link')->maxLength(500)->requiredWith('header_cta_label')
                    ->regex('#^(/|https?://|tel:|mailto:)#')
                    ->validationMessages(['regex' => 'Linkul trebuie să înceapă cu /, https://, tel: sau mailto:.']),
                Textarea::make('footer_text')->label('Text subsol')->rows(3)->maxLength(1000)->columnSpanFull(),
            ]),
            Section::make('Mentenanță și conținut')->schema([
                Textarea::make('maintenance_message')->label('Mesaj afișat în modul mentenanță')->rows(3)->maxLength(1000),
                Toggle::make('allow_html_embeds')->label('Permite hărți / video încorporate (iframe) în conținut')
                    ->helperText('Doar YouTube și Google Maps sunt acceptate de filtrul de conținut.'),
            ]),
        ];
    }

    protected static function mediaLabel(Media $media): string
    {
        return ($media->title ?: $media->filename).' (#'.$media->id.')';
    }
}
