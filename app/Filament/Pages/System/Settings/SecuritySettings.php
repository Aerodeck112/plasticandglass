<?php

namespace App\Filament\Pages\System\Settings;

use App\Services\System\LoginThrottle;
use App\Services\System\PasswordPolicy;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;

/**
 * Sistem → Setări → Securitate: MFA, sessions, password policy, login lockout, upload limits.
 */
class SecuritySettings extends SettingsPage
{
    protected static ?string $navigationLabel = 'Securitate';

    protected static ?string $title = 'Setări – Securitate';

    protected static ?string $slug = 'system/settings/security';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-shield-check';

    public static function group(): string
    {
        return 'security';
    }

    public static function keys(): array
    {
        return [
            'mfa_required' => false,
            'session_lifetime_minutes' => (int) config('session.lifetime', 120),
            'password_min_length' => PasswordPolicy::DEFAULT_MIN_LENGTH,
            'password_require_mixed' => true,
            'password_require_symbols' => false,
            'login_max_attempts' => LoginThrottle::DEFAULT_MAX_ATTEMPTS,
            'login_lockout_minutes' => LoginThrottle::DEFAULT_LOCKOUT_MINUTES,
            'upload_max_image_kb' => (int) config('platform.security.uploads.max_image_kb', 10240),
            'upload_max_document_kb' => (int) config('platform.security.uploads.max_document_kb', 10240),
            'csp_report_only' => false,
        ];
    }

    public static function casts(): array
    {
        return [
            'mfa_required' => 'bool', 'session_lifetime_minutes' => 'int', 'password_min_length' => 'int',
            'password_require_mixed' => 'bool', 'password_require_symbols' => 'bool',
            'login_max_attempts' => 'int', 'login_lockout_minutes' => 'int',
            'upload_max_image_kb' => 'int', 'upload_max_document_kb' => 'int', 'csp_report_only' => 'bool',
        ];
    }

    protected function fields(): array
    {
        $int = fn (string $name, string $label, int $min, int $max): TextInput => TextInput::make($name)->label($label)
            ->numeric()->integer()->required()->minValue($min)->maxValue($max);

        return [
            Section::make('Autentificare')->columns(2)->schema([
                Toggle::make('mfa_required')->label('Autentificare în doi pași obligatorie pentru toți utilizatorii')
                    ->helperText('La următoarea autentificare, fiecare utilizator fără aplicație de autentificare va fi obligat să o configureze.')
                    ->columnSpanFull(),
                $int('session_lifetime_minutes', 'Durata sesiunii (minute de inactivitate)', 5, 43200),
                $int('login_max_attempts', 'Încercări de autentificare eșuate permise', 3, 20),
                $int('login_lockout_minutes', 'Durata blocării după depășire (minute)', 1, 1440),
            ]),
            Section::make('Politica de parole')->columns(2)->schema([
                $int('password_min_length', 'Lungime minimă', PasswordPolicy::MIN_LENGTH_FLOOR, 64),
                Toggle::make('password_require_mixed')->label('Litere mari, litere mici și cifre obligatorii')->inline(false),
                Toggle::make('password_require_symbols')->label('Simbol obligatoriu')->inline(false),
            ]),
            Section::make('Fișiere încărcate')->columns(2)->schema([
                $int('upload_max_image_kb', 'Dimensiune maximă imagine (KB)', 256, 51200),
                $int('upload_max_document_kb', 'Dimensiune maximă document (KB)', 256, 51200),
            ]),
            Section::make('Antete de securitate')->schema([
                Toggle::make('csp_report_only')->label('Content-Security-Policy doar în mod raportare')
                    ->helperText('Activați temporar doar pentru depanare: în acest mod politica nu blochează nimic.'),
            ]),
        ];
    }

    protected function afterSave(): void
    {
        $lifetime = (int) settings('security.session_lifetime_minutes', 0);

        if ($lifetime >= 5) {
            config(['session.lifetime' => $lifetime]);
        }
    }
}
