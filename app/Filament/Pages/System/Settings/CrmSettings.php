<?php

namespace App\Filament\Pages\System\Settings;

use App\Models\User;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;

/**
 * Sistem → Setări → CRM: commercial limits and defaults used by the CRM module.
 */
class CrmSettings extends SettingsPage
{
    protected static ?string $navigationLabel = 'CRM';

    protected static ?string $title = 'Setări – CRM';

    protected static ?string $slug = 'system/settings/crm';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-briefcase';

    public static function group(): string
    {
        return 'crm';
    }

    public static function keys(): array
    {
        return [
            'max_discount_percent' => null,
            'quote_validity_days' => null,
            'appointment_default_minutes' => 60,
            'appointment_reminder_minutes' => 1440,
            'claim_deadline_alert_days' => 2,
            'default_lead_assignee_id' => null,
        ];
    }

    public static function casts(): array
    {
        return [
            'max_discount_percent' => 'float', 'quote_validity_days' => 'int', 'appointment_default_minutes' => 'int',
            'appointment_reminder_minutes' => 'int', 'claim_deadline_alert_days' => 'int', 'default_lead_assignee_id' => 'int',
        ];
    }

    protected function fields(): array
    {
        return [
            Section::make('Oferte')->columns(2)->schema([
                TextInput::make('max_discount_percent')->label('Reducere maximă fără aprobare (%)')->numeric()->minValue(0)->maxValue(100)->step('0.01')
                    ->helperText('Peste acest prag, oferta necesită aprobarea unui utilizator cu dreptul „aprobare reducere”. Gol = fără limită.'),
                TextInput::make('quote_validity_days')->label('Valabilitate implicită ofertă (zile)')->numeric()->integer()->minValue(1)->maxValue(365),
            ]),
            Section::make('Programări și dosare')->columns(2)->schema([
                TextInput::make('appointment_default_minutes')->label('Durata implicită a unei programări (minute)')->numeric()->integer()->minValue(5)->maxValue(1440),
                TextInput::make('appointment_reminder_minutes')->label('Reamintire programare cu … minute înainte')->numeric()->integer()->minValue(0)->maxValue(20160)
                    ->helperText('1440 = cu o zi înainte. 0 = fără reamintire.'),
                TextInput::make('claim_deadline_alert_days')->label('Alertă termen dosar daună cu … zile înainte')->numeric()->integer()->minValue(0)->maxValue(60),
            ]),
            Section::make('Solicitări')->schema([
                Select::make('default_lead_assignee_id')->label('Responsabil implicit pentru solicitările noi')
                    ->options(fn (): array => User::query()->active()->orderBy('name')->pluck('name', 'id')->all())
                    ->searchable()
                    ->exists(User::class, 'id')
                    ->helperText('Gol = solicitările noi rămân nealocate.'),
            ]),
        ];
    }
}
