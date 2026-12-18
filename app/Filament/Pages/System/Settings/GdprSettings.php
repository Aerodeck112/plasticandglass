<?php

namespace App\Filament\Pages\System\Settings;

use App\Services\Gdpr\RetentionPolicy;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Illuminate\Support\Facades\Artisan;

/**
 * Sistem → Setări → GDPR: policy versions (stored with every consent), contact, retention periods.
 */
class GdprSettings extends SettingsPage
{
    protected static ?string $navigationLabel = 'GDPR';

    protected static ?string $title = 'Setări – GDPR';

    protected static ?string $slug = 'system/settings/gdpr';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-lock-closed';

    public static function group(): string
    {
        return 'gdpr';
    }

    public static function keys(): array
    {
        $keys = [
            'policy_version' => null,
            'cookie_policy_version' => null,
            'terms_version' => null,
            'dpo_email' => null,
            'dpo_name' => null,
            'cookie_banner_enabled' => true,
            'processing_notice' => null,
            'retention_enabled' => false,
        ];

        foreach (RetentionPolicy::DEFAULTS as $rule => $months) {
            $keys['retention_'.$rule.'_months'] = $months;
        }

        return $keys;
    }

    public static function casts(): array
    {
        $casts = ['cookie_banner_enabled' => 'bool', 'retention_enabled' => 'bool'];

        foreach (array_keys(RetentionPolicy::DEFAULTS) as $rule) {
            $casts['retention_'.$rule.'_months'] = 'int';
        }

        return $casts;
    }

    public function loadState(): array
    {
        $state = parent::loadState();
        $policy = app(RetentionPolicy::class);

        // A saved 0 / blank means "keep forever" and must be shown as such, not replaced by the default.
        foreach (array_keys(RetentionPolicy::DEFAULTS) as $rule) {
            $state['retention_'.$rule.'_months'] = $policy->months($rule) ?: null;
        }

        return $state;
    }

    protected function mutateBeforeSave(array $state): array
    {
        foreach (array_keys(RetentionPolicy::DEFAULTS) as $rule) {
            $state['retention_'.$rule.'_months'] = (int) ($state['retention_'.$rule.'_months'] ?? 0);
        }

        return $state;
    }

    protected function fields(): array
    {
        $version = fn (string $name, string $label): TextInput => TextInput::make($name)->label($label)->maxLength(32)
            ->regex('/^[A-Za-z0-9._-]+$/')->validationMessages(['regex' => 'Folosiți doar litere, cifre, punct și cratimă (ex. 1.2 sau 2026-05).']);

        $months = [];

        foreach (array_keys(RetentionPolicy::DEFAULTS) as $rule) {
            $months[] = TextInput::make('retention_'.$rule.'_months')
                ->label(__('system.retention.rules.'.$rule))
                ->numeric()->integer()->minValue(0)->maxValue(240)->suffix('luni')
                ->helperText($rule === 'audit_logs' ? 'Gol sau 0 = se păstrează nelimitat. Recomandat: cel puțin 12 luni.' : 'Gol sau 0 = se păstrează nelimitat.');
        }

        return [
            Section::make('Versiuni documente')
                ->description('Versiunea în vigoare este salvată împreună cu fiecare consimțământ. Modificați-o de fiecare dată când publicați un text nou.')
                ->columns(3)->schema([
                    $version('policy_version', 'Politica de confidențialitate'),
                    $version('cookie_policy_version', 'Politica de cookie-uri'),
                    $version('terms_version', 'Termeni și condiții'),
                ]),
            Section::make('Contact protecția datelor')->columns(2)->schema([
                TextInput::make('dpo_name')->label('Persoană / departament responsabil')->maxLength(255),
                TextInput::make('dpo_email')->label('E-mail pentru solicitări privind datele personale')->email()->maxLength(255),
                Toggle::make('cookie_banner_enabled')->label('Afișează bannerul de consimțământ pentru cookie-uri')->columnSpanFull(),
                Textarea::make('processing_notice')->label('Nota de informare afișată lângă formulare')->rows(4)->maxLength(2000)->columnSpanFull()
                    ->helperText('Textul scurt de informare privind prelucrarea datelor, afișat sub formularele publice. Gol = nu se afișează.'),
            ]),
            Section::make('Perioade de retenție')
                ->description('Datele mai vechi decât perioada aleasă sunt șterse definitiv de sarcina programată zilnică. Perioadele trebuie să corespundă politicii de confidențialitate publicate.')
                ->columns(2)->schema([
                    Toggle::make('retention_enabled')->label('Aplică automat perioadele de retenție (zilnic)')
                        ->helperText('ATENȚIE: cât timp este dezactivat, NIMIC nu este șters automat, deci perioadele de mai jos – cele declarate în Politica de confidențialitate publicată – nu sunt respectate în practică. Activați după ce ați verificat cifrele cu „Simulează retenția”. Odată activat, datele mai vechi sunt șterse definitiv în fiecare noapte.')
                        ->columnSpanFull(),
                    ...$months,
                ]),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('simulateRetention')
                ->label('Simulează retenția')
                ->icon('heroicon-o-eye')
                ->color('gray')
                ->visible(fn (): bool => static::canAccess())
                ->action(function (): void {
                    abort_unless(static::canAccess(), 403);

                    Artisan::call('gdpr:apply-retention', ['--dry-run' => true]);

                    Notification::make()->info()->persistent()
                        ->title(__('system.retention.dry_run_title'))
                        ->body(trim(Artisan::output()))
                        ->send();
                }),
            Action::make('applyRetention')
                ->label('Aplică retenția acum')
                ->icon('heroicon-o-trash')
                ->color('danger')
                ->visible(fn (): bool => static::canAccess())
                ->requiresConfirmation()
                ->modalDescription('Datele mai vechi decât perioadele SALVATE vor fi șterse definitiv. Operațiunea nu poate fi anulată.')
                ->action(function (): void {
                    abort_unless(static::canAccess(), 403);

                    $code = Artisan::call('gdpr:apply-retention', ['--force' => true]);

                    Notification::make()->persistent()
                        ->status($code === 0 ? 'success' : 'danger')
                        ->title($code === 0 ? __('system.retention.applied_title') : __('system.retention.failed_title'))
                        ->body(trim(Artisan::output()))
                        ->send();
                }),
        ];
    }
}
