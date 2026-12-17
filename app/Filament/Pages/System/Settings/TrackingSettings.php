<?php

namespace App\Filament\Pages\System\Settings;

use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;

/**
 * Sistem → Setări → Analytics & tracking. Only identifiers are stored here; scripts are loaded by the public site
 * after cookie consent. No personal data is ever sent to these platforms.
 */
class TrackingSettings extends SettingsPage
{
    protected static ?string $navigationLabel = 'Analytics și tracking';

    protected static ?string $title = 'Setări – Analytics și tracking';

    protected static ?string $slug = 'system/settings/tracking';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-chart-bar';

    public const PATTERNS = [
        'ga4_measurement_id' => '/^G-[A-Z0-9]{4,20}$/',
        'gtm_id' => '/^GTM-[A-Z0-9]{4,12}$/',
        'google_ads_id' => '/^AW-[0-9]{6,15}$/',
        'google_ads_lead_label' => '/^[A-Za-z0-9_-]{6,40}$/',
        'google_ads_call_label' => '/^[A-Za-z0-9_-]{6,40}$/',
        'meta_pixel_id' => '/^[0-9]{5,20}$/',
        'search_console_verification' => '/^[A-Za-z0-9_-]{20,100}$/',
    ];

    public static function group(): string
    {
        return 'analytics';
    }

    public static function keys(): array
    {
        return [
            'internal_enabled' => true,
            'ga4_measurement_id' => null,
            'gtm_id' => null,
            'google_ads_id' => null,
            'google_ads_lead_label' => null,
            'google_ads_call_label' => null,
            'meta_pixel_id' => null,
            'search_console_verification' => null,
        ];
    }

    public static function casts(): array
    {
        return ['internal_enabled' => 'bool'];
    }

    public static function secrets(): array
    {
        return ['meta_capi_token'];
    }

    protected function fields(): array
    {
        $id = fn (string $name, string $label, string $example): TextInput => TextInput::make($name)->label($label)
            ->maxLength(100)->placeholder($example)->regex(self::PATTERNS[$name])
            ->validationMessages(['regex' => "Format invalid. Exemplu: {$example}"]);

        return [
            Section::make('Statistici interne')
                ->description('Evenimente anonime înregistrate pe server, fără cookie-uri și fără servicii externe.')
                ->schema([
                    Toggle::make('internal_enabled')->label('Înregistrează statistici interne'),
                ]),
            Section::make('Google')->columns(2)->schema([
                $id('ga4_measurement_id', 'ID măsurare GA4', 'G-XXXXXXXXXX'),
                $id('gtm_id', 'ID Google Tag Manager', 'GTM-XXXXXXX'),
                $id('google_ads_id', 'ID Google Ads', 'AW-123456789'),
                $id('google_ads_lead_label', 'Etichetă conversie – formular trimis', 'AbC-D_efGhIjKlMnOp'),
                $id('google_ads_call_label', 'Etichetă conversie – apel telefonic', 'AbC-D_efGhIjKlMnOp'),
                $id('search_console_verification', 'Cod verificare Search Console', 'valoarea atributului content')
                    ->helperText('Doar valoarea din meta tag-ul google-site-verification.'),
            ]),
            Section::make('Meta (Facebook / Instagram)')->columns(2)->schema([
                $id('meta_pixel_id', 'ID Meta Pixel', '123456789012345'),
                ...$this->secretField('meta_capi_token', 'Token Conversions API'),
            ]),
        ];
    }
}
