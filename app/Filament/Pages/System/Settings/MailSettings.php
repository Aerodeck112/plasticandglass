<?php

namespace App\Filament\Pages\System\Settings;

use App\Services\System\DnsChecker;
use App\Services\System\MailConfigurator;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;

/**
 * Sistem → Setări → E-mail: two mailers (transactional + marketing), test message, SPF / DKIM / DMARC check.
 * SMTP passwords are encrypted and write-only.
 */
class MailSettings extends SettingsPage
{
    protected static ?string $navigationLabel = 'E-mail / SMTP';

    protected static ?string $title = 'Setări – E-mail / SMTP';

    protected static ?string $slug = 'system/settings/mail';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-envelope';

    /** @var array<string, mixed>|null result of the last DNS check (rendered below the form) */
    public ?array $dnsReport = null;

    public static function group(): string
    {
        return 'mail';
    }

    public static function keys(): array
    {
        return [
            'from_name' => null,
            'from_address' => null,
            'reply_to' => null,
            'smtp_host' => null,
            'smtp_port' => null,
            'smtp_encryption' => 'tls',
            'smtp_username' => null,
            'marketing_same_as_transactional' => false,
            'marketing_from_name' => null,
            'marketing_from_address' => null,
            'marketing_reply_to' => null,
            'marketing_smtp_host' => null,
            'marketing_smtp_port' => null,
            'marketing_smtp_encryption' => 'tls',
            'marketing_smtp_username' => null,
            'dkim_selector' => null,
        ];
    }

    public static function casts(): array
    {
        return ['smtp_port' => 'int', 'marketing_smtp_port' => 'int', 'marketing_same_as_transactional' => 'bool'];
    }

    public static function secrets(): array
    {
        return ['smtp_password', 'marketing_smtp_password'];
    }

    protected function fields(): array
    {
        $mailer = function (string $prefix): array {
            return [
                TextInput::make($prefix.'from_name')->label('Nume expeditor')->maxLength(255),
                TextInput::make($prefix.'from_address')->label('Adresă expeditor')->email()->maxLength(255),
                TextInput::make($prefix.'reply_to')->label('Adresă pentru răspunsuri (Reply-To)')->email()->maxLength(255),
                TextInput::make($prefix.'smtp_host')->label('Server SMTP')->maxLength(255)
                    ->regex('/^[A-Za-z0-9]([A-Za-z0-9.\-]*[A-Za-z0-9])?$/')
                    ->validationMessages(['regex' => 'Introduceți doar numele serverului, ex. mail.domeniu.ro'])
                    ->helperText('Gol = e-mailurile nu sunt trimise, ci doar scrise în jurnalul aplicației.'),
                TextInput::make($prefix.'smtp_port')->label('Port')->numeric()->integer()->minValue(1)->maxValue(65535)->placeholder('587'),
                Select::make($prefix.'smtp_encryption')->label('Criptare')->selectablePlaceholder(false)->options([
                    'tls' => 'STARTTLS (port 587)',
                    'ssl' => 'SSL/TLS (port 465)',
                    'none' => 'Fără criptare (nerecomandat)',
                ]),
                TextInput::make($prefix.'smtp_username')->label('Utilizator SMTP')->maxLength(255)->autocomplete('off'),
                ...$this->secretField($prefix.'smtp_password', 'Parolă SMTP'),
            ];
        };

        return [
            Section::make('E-mailuri tranzacționale')
                ->description('Oferte, notificări, invitații, confirmări, solicitări GDPR.')
                ->columns(2)->schema($mailer('')),
            Section::make('E-mailuri de marketing')
                ->description('Campanii și newslettere. Recomandat: un subdomeniu sau un cont separat, pentru a proteja reputația adresei principale.')
                ->columns(2)->schema([
                    Toggle::make('marketing_same_as_transactional')->label('Folosește același server SMTP ca e-mailurile tranzacționale')
                        ->live()->columnSpanFull(),
                    ...array_map(
                        fn ($component) => str_contains((string) $component->getName(), 'smtp_')
                            ? $component->hidden(fn (Get $get): bool => (bool) $get('marketing_same_as_transactional'))
                            : $component,
                        $mailer('marketing_'),
                    ),
                ]),
            Section::make('Autentificarea domeniului')->schema([
                TextInput::make('dkim_selector')->label('Selector DKIM')->maxLength(63)->regex('/^[A-Za-z0-9._-]+$/')
                    ->helperText('Îl primiți de la furnizorul de e-mail (ex. „default”, „google”, „selector1”). Gol = sunt încercați selectorii uzuali.'),
            ]),
        ];
    }

    protected function getHeaderActions(): array
    {
        $mailers = ['transactional' => __('system.mail.mailers.transactional'), 'marketing' => __('system.mail.mailers.marketing')];

        return [
            Action::make('sendTest')
                ->label('Trimite e-mail de test')
                ->icon('heroicon-o-paper-airplane')
                ->visible(fn (): bool => static::canAccess())
                ->modalDescription('Se folosesc setările SALVATE. Salvați formularul înainte de a trimite testul.')
                ->schema([
                    Select::make('mailer')->label('Canal')->options($mailers)->default('transactional')->required()->selectablePlaceholder(false),
                    TextInput::make('to')->label('Trimite către')->email()->required()->maxLength(255)
                        ->default(fn (): ?string => auth()->user()?->email),
                ])
                ->action(function (array $data): void {
                    abort_unless(static::canAccess(), 403);

                    $this->runTest((string) $data['mailer'], (string) $data['to']);
                }),
            Action::make('checkDns')
                ->label('Verifică SPF / DKIM / DMARC')
                ->icon('heroicon-o-magnifying-glass')
                ->color('gray')
                ->visible(fn (): bool => static::canAccess())
                ->schema([
                    Select::make('mailer')->label('Canal')->options($mailers)->default('transactional')->required()->selectablePlaceholder(false),
                ])
                ->action(function (array $data): void {
                    abort_unless(static::canAccess(), 403);

                    $this->runDnsCheck((string) $data['mailer']);
                }),
        ];
    }

    protected function runTest(string $mailer, string $to): void
    {
        $mailer = in_array($mailer, MailConfigurator::MAILERS, true) ? $mailer : 'transactional';
        $configurator = app(MailConfigurator::class);
        $result = $configurator->sendTest($mailer, $to);

        audit('settings.mail_test', null, ['mailer' => $mailer, 'ok' => $result['ok'], 'transport' => $result['transport']]);

        if (! $result['ok']) {
            Notification::make()->danger()->persistent()
                ->title(__('system.mail.test.failed'))
                ->body($result['error'])
                ->send();

            return;
        }

        if ($result['transport'] !== 'smtp') {
            Notification::make()->warning()->persistent()
                ->title(__('system.mail.test.not_configured_title'))
                ->body(__('system.mail.test.not_configured_body', ['transport' => $result['transport']]))
                ->send();

            return;
        }

        Notification::make()->success()->title(__('system.mail.test.sent', ['to' => $to]))->send();
    }

    protected function runDnsCheck(string $mailer): void
    {
        $mailer = in_array($mailer, MailConfigurator::MAILERS, true) ? $mailer : 'transactional';
        $address = app(MailConfigurator::class)->fromAddress($mailer);
        $domain = DnsChecker::domainOf(settings(MailConfigurator::prefix($mailer).'from_address') ?: ($mailer === 'marketing' ? settings('mail.from_address') : null));

        if ($domain === null) {
            $this->dnsReport = null;

            Notification::make()->warning()->title(__('system.mail.dns.no_domain'))->send();

            return;
        }

        $this->dnsReport = app(DnsChecker::class)->check($domain, settings('mail.dkim_selector')) + ['mailer' => $mailer, 'address' => $address];

        if (! $this->dnsReport['available']) {
            Notification::make()->warning()->title(__('system.mail.dns.unavailable'))->send();
        }
    }

    protected function afterSave(): void
    {
        app(MailConfigurator::class)->apply();
    }

    public function getFooterView(): ?string
    {
        return 'filament.system.mail-dns-report';
    }
}
