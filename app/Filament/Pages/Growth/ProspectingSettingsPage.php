<?php

namespace App\Filament\Pages\Growth;

use App\Filament\Pages\System\Settings\SettingsPage;
use App\Services\Prospecting\IndustryCatalog;
use App\Services\Prospecting\ProspectingSettings;
use App\Services\Prospecting\ProspectScorer;
use Filament\Facades\Filament;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Support\Components\Attributes\Unexposed;

/**
 * Creștere → Setări prospectare: on/off switch of the automatic runs, geographic and industry targeting,
 * per-run limits and the weights of the opportunity score. Stored in the `b2b` settings group.
 */
class ProspectingSettingsPage extends SettingsPage
{
    protected static bool $shouldRegisterNavigation = true;

    protected static string|\UnitEnum|null $navigationGroup = 'Creștere';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-adjustments-horizontal';

    protected static ?string $navigationLabel = 'Setări prospectare';

    protected static ?string $title = 'Setări – Prospectare B2B';

    protected static ?string $slug = 'growth/prospecting-settings';

    protected static ?int $navigationSort = 13;

    public static function getNavigationLabel(): string
    {
        return 'Setări prospectare';
    }

    public static function canAccess(): bool
    {
        return (bool) Filament::auth()->user()?->can('prospects.approve');
    }

    public static function group(): string
    {
        return 'b2b';
    }

    public static function keys(): array
    {
        $keys = ProspectingSettings::DEFAULTS;
        unset($keys['ai_cost_per_call_estimate']);

        return $keys;
    }

    public static function casts(): array
    {
        return [
            'prospecting_enabled' => 'bool', 'run_interval_hours' => 'int', 'max_new_prospects_per_run' => 'int',
            'max_http_requests_per_run' => 'int', 'http_daily_budget' => 'int', 'http_host_delay_ms' => 'int',
            'max_ai_calls_per_run' => 'int', 'max_ai_cost_per_run' => 'float', 'max_runtime_seconds' => 'int',
            'proposals_top_n' => 'int', 'min_score_for_proposal' => 'int', 'daily_prospect_limit' => 'int',
        ];
    }

    protected function fields(): array
    {
        $int = fn (string $name, string $label, int $min, int $max): TextInput => TextInput::make($name)->label($label)
            ->numeric()->integer()->minValue($min)->maxValue($max)->required();

        $weights = [];

        foreach (ProspectScorer::CRITERIA as $criterion) {
            $weights[] = TextInput::make('score_weights.'.$criterion)->label((string) __('growth.score.criteria.'.$criterion))
                ->numeric()->integer()->minValue(0)->maxValue(100)->required();
        }

        return [
            Section::make('Prospectare automată')
                ->description('Dezactivată implicit. Când este activă, o rulare pornește noaptea, cel mult o dată la intervalul de mai jos. O rulare doar colectează, verifică și evaluează – nu trimite niciun mesaj.')
                ->columns(2)->schema([
                    Toggle::make('prospecting_enabled')->label('Activează prospectarea automată')->inline(false),
                    $int('run_interval_hours', 'Interval între rulări (ore)', 12, 720),
                ]),
            Section::make('Zona țintă')->columns(2)->schema([
                TagsInput::make('target_localities')->label('Localități țintă')->placeholder('Adaugă localitate'),
                TagsInput::make('target_counties')->label('Județe țintă')->placeholder('Adaugă județ'),
                TagsInput::make('nearby_counties')->label('Județe învecinate (punctaj parțial)')->placeholder('Adaugă județ')->columnSpanFull(),
            ]),
            Section::make('Domenii țintă')->schema([
                CheckboxList::make('target_industries')->hiddenLabel()->options(fn (): array => IndustryCatalog::options())->columns(3),
            ]),
            Section::make('Limite pe rulare')
                ->description('Limitele protejează site-urile interogate și găzduirea partajată. La atingerea unei limite, rularea se oprește curat și raportează limita.')
                ->columns(3)->schema([
                    $int('max_new_prospects_per_run', 'Prospecte noi pe rulare', 1, 500),
                    TextInput::make('daily_prospect_limit')->label('Prospecte noi pe zi (opțional)')->numeric()->integer()->minValue(1)->maxValue(5000),
                    $int('max_http_requests_per_run', 'Cereri HTTP pe rulare', 1, 2000),
                    $int('http_daily_budget', 'Cereri HTTP pe zi', 1, 20000),
                    $int('http_host_delay_ms', 'Pauză între cereri către același site (ms)', 500, 60000),
                    $int('max_runtime_seconds', 'Durata unui lot de execuție (secunde)', 10, 50)
                        ->helperText('Păstrați sub 50 de secunde pe găzduire partajată.'),
                    $int('max_ai_calls_per_run', 'Apeluri AI pe rulare', 0, 200),
                    TextInput::make('max_ai_cost_per_run')->label('Cost AI maxim pe rulare (USD)')->numeric()->minValue(0)->maxValue(1000)->step('0.01')->required(),
                    $int('proposals_top_n', 'Ciorne de propuneri pe rulare', 0, 100),
                    $int('min_score_for_proposal', 'Scor minim pentru ciornă', 0, 100),
                ]),
            Section::make('Ponderile scorului de oportunitate')
                ->description('Ponderile sunt normalizate automat astfel încât scorul maxim să fie 100. Modificările se aplică la următoarea evaluare a fiecărui prospect.')
                ->columns(3)->schema($weights),
        ];
    }

    protected function mutateBeforeSave(array $state): array
    {
        foreach (['target_localities', 'target_counties', 'nearby_counties', 'target_industries'] as $key) {
            $state[$key] = array_values(array_unique(array_filter(array_map(fn ($v) => trim((string) $v), (array) ($state[$key] ?? [])), fn (string $v) => $v !== '')));
        }

        $state['target_industries'] = array_values(array_intersect($state['target_industries'], IndustryCatalog::keys()));
        $state['score_weights'] = array_map('intval', array_intersect_key((array) ($state['score_weights'] ?? []), array_flip(ProspectScorer::CRITERIA)));

        return $state;
    }

    #[Unexposed]
    public function getSubNavigation(): array
    {
        return [];
    }
}
