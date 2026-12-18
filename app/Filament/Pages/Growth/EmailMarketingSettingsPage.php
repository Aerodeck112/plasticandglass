<?php

namespace App\Filament\Pages\Growth;

use App\Filament\Pages\System\Settings\SettingsPage;
use App\Services\EmailMarketing\EmailMarketingSettings;
use App\Services\EmailMarketing\ImapBounceChecker;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Support\Components\Attributes\Unexposed;

/**
 * Creștere → Setări e-mail marketing: sending throttles, tracking, the four-eyes rule, the signed webhook for
 * bounces / complaints and the optional IMAP bounce mailbox. Stored in the `email_marketing` settings group.
 */
class EmailMarketingSettingsPage extends SettingsPage
{
    protected static bool $shouldRegisterNavigation = true;

    protected static string|\UnitEnum|null $navigationGroup = 'Creștere';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-cog-8-tooth';

    protected static ?string $navigationLabel = 'Setări e-mail marketing';

    protected static ?string $title = 'Setări – E-mail marketing';

    protected static ?string $slug = 'growth/email-marketing-settings';

    protected static ?int $navigationSort = 36;

    public static function getNavigationLabel(): string
    {
        return 'Setări e-mail marketing';
    }

    public static function canAccess(): bool
    {
        return (bool) Filament::auth()->user()?->can('email_marketing.approve');
    }

    public static function group(): string
    {
        return 'email_marketing';
    }

    public static function keys(): array
    {
        return EmailMarketingSettings::DEFAULTS + ['imap_host' => null, 'imap_port' => 993, 'imap_username' => null, 'imap_folder' => 'INBOX'];
    }

    public static function secrets(): array
    {
        return ['webhook_secret', 'imap_password'];
    }

    public static function casts(): array
    {
        return [
            'per_minute' => 'int', 'per_hour' => 'int', 'batch_size' => 'int', 'soft_bounce_threshold' => 'int',
            'track_opens' => 'bool', 'track_clicks' => 'bool', 'four_eyes' => 'bool', 'imap_port' => 'int',
        ];
    }

    protected function fields(): array
    {
        $imapSupported = app(ImapBounceChecker::class)->isSupported();
        [$webhookInput, $webhookClear] = $this->secretField('webhook_secret', 'Secret partajat pentru webhook');
        [$imapInput, $imapClear] = $this->secretField('imap_password', 'Parolă IMAP');

        return [
            Section::make('Ritm de trimitere')
                ->description('Respectați limitele furnizorului de e-mail (pe găzduire partajată, de regulă 100–300 de mesaje pe oră). Trimiterea se face în loturi, la fiecare minut, de către sarcinile programate.')
                ->columns(3)->schema([
                    TextInput::make('per_minute')->label('Mesaje pe minut')->numeric()->integer()->minValue(1)->maxValue(600)->required(),
                    TextInput::make('per_hour')->label('Mesaje pe oră')->numeric()->integer()->minValue(1)->maxValue(20000)->required(),
                    TextInput::make('batch_size')->label('Mesaje pe lot')->numeric()->integer()->minValue(1)->maxValue(200)->required(),
                ]),
            Section::make('Urmărire și reguli')->columns(2)->schema([
                Toggle::make('track_opens')->label('Urmărește deschiderile (pixel)')->inline(false),
                Toggle::make('track_clicks')->label('Urmărește clickurile (redirecționare semnată)')->inline(false),
                Toggle::make('four_eyes')->label('Aprobarea trebuie dată de altă persoană decât autorul')->inline(false),
                TextInput::make('soft_bounce_threshold')->label('Respingeri temporare până la excludere')->numeric()->integer()->minValue(1)->maxValue(20)->required(),
            ]),
            Section::make('Webhook pentru respingeri și reclamații')
                ->description('Adresă: '.route('growth.webhooks.email-events').' — cererile trebuie semnate cu antetul X-Signature: sha256=<HMAC-SHA256 al corpului cererii, cu secretul de mai jos>. Fără secret, webhook-ul refuză orice cerere.')
                ->columns(2)->schema([
                    $webhookInput->minLength(16)->validationMessages(['min' => 'Secretul trebuie să aibă cel puțin 16 caractere.']),
                    $webhookClear,
                ]),
            Section::make('Căsuță IMAP pentru respingeri (opțional)')
                ->description($imapSupported
                    ? 'Mesajele de respingere (DSN) necitite din această căsuță sunt procesate o dată pe oră.'
                    : 'Extensia PHP „imap” nu este instalată pe acest server, deci verificarea automată nu este disponibilă. Folosiți importul de respingeri sau webhook-ul.')
                ->columns(2)->schema([
                    TextInput::make('imap_host')->label('Server IMAP')->maxLength(255)->regex('/^[A-Za-z0-9.\-]+$/'),
                    TextInput::make('imap_port')->label('Port (SSL)')->numeric()->integer()->minValue(1)->maxValue(65535),
                    TextInput::make('imap_username')->label('Utilizator')->maxLength(255),
                    TextInput::make('imap_folder')->label('Dosar')->maxLength(64)->regex('/^[A-Za-z0-9 ._\-\/]+$/'),
                    $imapInput,
                    $imapClear,
                ]),
        ];
    }

    #[Unexposed]
    public function getSubNavigation(): array
    {
        return [];
    }
}
