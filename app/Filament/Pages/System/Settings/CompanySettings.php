<?php

namespace App\Filament\Pages\System\Settings;

use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\Carbon;

/**
 * Sistem → Setări generale → Companie. Every value is optional; nothing is prefilled or invented – the public
 * site hides whatever is left empty.
 */
class CompanySettings extends SettingsPage
{
    protected static bool $shouldRegisterNavigation = true;

    protected static ?string $navigationLabel = 'Setări generale';

    protected static ?string $title = 'Setări – Companie';

    protected static ?string $slug = 'system/settings/company';

    protected static ?int $navigationSort = 10;

    public const DAYS = [
        'monday' => 'Luni',
        'tuesday' => 'Marți',
        'wednesday' => 'Miercuri',
        'thursday' => 'Joi',
        'friday' => 'Vineri',
        'saturday' => 'Sâmbătă',
        'sunday' => 'Duminică',
    ];

    public static function getNavigationLabel(): string
    {
        return 'Setări generale';
    }

    public static function group(): string
    {
        return 'company';
    }

    public static function keys(): array
    {
        return array_fill_keys([
            'name', 'legal_name', 'cui', 'reg_com', 'euid', 'founded_on', 'vat_rate',
            'address', 'city', 'county', 'postal_code', 'country',
            'phone', 'phone_alt', 'whatsapp', 'email', 'email_alt', 'website',
            'schedule', 'schedule_note',
            'geo_lat', 'geo_lng', 'maps_url', 'maps_embed_url', 'google_reviews_url',
            'facebook_url', 'instagram_url', 'youtube_url', 'tiktok_url', 'linkedin_url',
            'bank_name', 'iban',
        ], null);
    }

    public static function casts(): array
    {
        return ['vat_rate' => 'float', 'geo_lat' => 'float', 'geo_lng' => 'float'];
    }

    protected function fields(): array
    {
        $phone = fn (string $name, string $label): TextInput => TextInput::make($name)->label($label)->tel()->maxLength(32)
            ->regex('/^\+?[0-9 ()\/.\-]{6,32}$/')
            ->validationMessages(['regex' => 'Introduceți un număr de telefon valid (cifre, spații, +).']);

        $url = fn (string $name, string $label): TextInput => TextInput::make($name)->label($label)->url()->maxLength(500)
            ->startsWith(['https://', 'http://'])->placeholder('https://');

        $days = [];

        foreach (self::DAYS as $day => $label) {
            $days[] = Grid::make(4)->schema([
                Toggle::make("schedule.{$day}.closed")->label($label.' – închis')->inline(false)->live(),
                TimePicker::make("schedule.{$day}.open")->label('Deschidere')->seconds(false)
                    ->hidden(fn (Get $get): bool => (bool) $get("schedule.{$day}.closed"))
                    ->requiredWith("schedule.{$day}.close"),
                TimePicker::make("schedule.{$day}.close")->label('Închidere')->seconds(false)
                    ->hidden(fn (Get $get): bool => (bool) $get("schedule.{$day}.closed"))
                    ->requiredWith("schedule.{$day}.open")
                    ->rule(fn (Get $get): \Closure => function (string $attribute, mixed $value, \Closure $fail) use ($get, $day): void {
                        $open = $get("schedule.{$day}.open");

                        if (filled($open) && filled($value) && strtotime((string) $value) <= strtotime((string) $open)) {
                            $fail('Ora de închidere trebuie să fie după ora de deschidere.');
                        }
                    }),
            ]);
        }

        return [
            Section::make('Identitate')->columns(2)->schema([
                TextInput::make('name')->label('Denumire comercială')->maxLength(255),
                TextInput::make('legal_name')->label('Denumire juridică')->maxLength(255),
                TextInput::make('cui')->label('CUI / CIF')->maxLength(16)->regex('/^(RO)?\s?[0-9]{2,10}$/i')
                    ->validationMessages(['regex' => 'CUI-ul are între 2 și 10 cifre, opțional cu prefixul RO.']),
                TextInput::make('reg_com')->label('Nr. Registrul Comerțului')->maxLength(32),
                TextInput::make('euid')->label('EUID')->maxLength(64)->helperText('Identificatorul unic la nivel european, ex. ROONRC.J…'),
                DatePicker::make('founded_on')->label('Data înființării')->native(false)->displayFormat('d.m.Y')->maxDate(now()),
                TextInput::make('vat_rate')->label('Cota TVA implicită (%)')->numeric()->minValue(0)->maxValue(100)->step('0.01')
                    ->helperText('Folosită ca valoare implicită la ofertele noi. Lăsați gol dacă nu se aplică.'),
            ]),
            Section::make('Adresă')->columns(2)->schema([
                TextInput::make('address')->label('Stradă, număr')->maxLength(500)->columnSpanFull(),
                TextInput::make('city')->label('Localitate')->maxLength(128),
                TextInput::make('county')->label('Județ')->maxLength(128),
                TextInput::make('country')->label('Țară (cod ISO)')->placeholder('RO')->length(2)->regex('/^[A-Za-z]{2}$/')
                    ->validationMessages(['regex' => 'Introduceți codul de țară din două litere, ex. RO.'])
                    ->dehydrateStateUsing(fn (?string $state): ?string => filled($state) ? strtoupper($state) : null),
                TextInput::make('postal_code')->label('Cod poștal')->maxLength(16),
            ]),
            Section::make('Contact')->columns(2)->schema([
                $phone('phone', 'Telefon principal'),
                $phone('phone_alt', 'Telefon secundar'),
                $phone('whatsapp', 'Număr WhatsApp')->helperText('În format internațional, ex. +40…'),
                TextInput::make('email')->label('E-mail principal')->email()->maxLength(255),
                TextInput::make('email_alt')->label('E-mail secundar')->email()->maxLength(255),
                $url('website', 'Adresă site'),
            ]),
            Section::make('Program')
                ->description('Completați doar zilele pentru care programul este cert. Zilele lăsate goale nu sunt afișate pe site.')
                ->schema([
                    ...$days,
                    Textarea::make('schedule_note')->label('Observații program')->rows(2)->maxLength(500),
                ]),
            Section::make('Localizare')->columns(2)->schema([
                TextInput::make('geo_lat')->label('Latitudine')->numeric()->minValue(-90)->maxValue(90)->step('any'),
                TextInput::make('geo_lng')->label('Longitudine')->numeric()->minValue(-180)->maxValue(180)->step('any'),
                $url('maps_url', 'Link Google Maps (locație)'),
                $url('maps_embed_url', 'Link Google Maps pentru hartă încorporată')
                    ->regex('#^https://www\.google\.com/maps/embed\?#')
                    ->validationMessages(['regex' => 'Linkul trebuie să înceapă cu https://www.google.com/maps/embed?'])
                    ->helperText('Din Google Maps: Distribuie → Încorporează o hartă → valoarea atributului src.'),
                $url('google_reviews_url', 'Link către recenziile Google')
                    ->helperText('Afișat pe site ca link „Vezi recenziile”. Recenziile nu sunt copiate pe site.'),
            ]),
            Section::make('Rețele sociale')->columns(2)->schema([
                $url('facebook_url', 'Facebook'),
                $url('instagram_url', 'Instagram'),
                $url('youtube_url', 'YouTube'),
                $url('tiktok_url', 'TikTok'),
                $url('linkedin_url', 'LinkedIn'),
            ]),
            Section::make('Date bancare')->columns(2)->schema([
                TextInput::make('bank_name')->label('Bancă')->maxLength(255),
                TextInput::make('iban')->label('IBAN')->maxLength(34)
                    ->dehydrateStateUsing(fn (?string $state): ?string => filled($state) ? strtoupper(preg_replace('/\s+/', '', $state)) : null)
                    ->rule(fn (): \Closure => function (string $attribute, mixed $value, \Closure $fail): void {
                        if (filled($value) && ! self::isValidIban((string) $value)) {
                            $fail('IBAN-ul introdus nu este valid.');
                        }
                    }),
            ]),
        ];
    }

    public function loadState(): array
    {
        $state = parent::loadState();
        $stored = is_array($state['schedule']) ? $state['schedule'] : [];
        $schedule = [];

        foreach (array_keys(self::DAYS) as $day) {
            $entry = is_array($stored[$day] ?? null) ? $stored[$day] : [];
            $schedule[$day] = [
                'closed' => (bool) ($entry['closed'] ?? false),
                'open' => $entry['open'] ?? null,
                'close' => $entry['close'] ?? null,
            ];
        }

        $state['schedule'] = $schedule;

        return $state;
    }

    /**
     * Stored shape (understood by the public site and the JSON-LD builder):
     * {"monday": {"label": "Luni", "open": "08:00", "close": "17:00", "closed": false}, "sunday": {"label": "Duminică", "closed": true}}
     * Days without information are omitted; an entirely empty schedule is stored as null.
     */
    protected function mutateBeforeSave(array $state): array
    {
        $schedule = [];

        foreach (self::DAYS as $day => $label) {
            $entry = (array) ($state['schedule'][$day] ?? []);

            if (! empty($entry['closed'])) {
                $schedule[$day] = ['label' => $label, 'closed' => true];
            } elseif (filled($entry['open'] ?? null) && filled($entry['close'] ?? null)) {
                $schedule[$day] = [
                    'label' => $label,
                    'open' => $this->time($entry['open']),
                    'close' => $this->time($entry['close']),
                    'closed' => false,
                ];
            }
        }

        $state['schedule'] = $schedule === [] ? null : $schedule;

        if (filled($state['founded_on'] ?? null)) {
            $state['founded_on'] = Carbon::parse($state['founded_on'])->format('Y-m-d');
        }

        return $state;
    }

    protected function time(mixed $value): string
    {
        return substr((string) $value, 0, 5);
    }

    public static function isValidIban(string $iban): bool
    {
        $iban = strtoupper(preg_replace('/\s+/', '', $iban) ?? '');

        if (! preg_match('/^[A-Z]{2}[0-9]{2}[A-Z0-9]{11,30}$/', $iban)) {
            return false;
        }

        if (str_starts_with($iban, 'RO') && strlen($iban) !== 24) {
            return false;
        }

        $rearranged = substr($iban, 4).substr($iban, 0, 4);
        $numeric = '';

        foreach (str_split($rearranged) as $char) {
            $numeric .= ctype_alpha($char) ? (string) (ord($char) - 55) : $char;
        }

        $remainder = 0;

        foreach (str_split($numeric) as $digit) {
            $remainder = ($remainder * 10 + (int) $digit) % 97;
        }

        return $remainder === 1;
    }
}
