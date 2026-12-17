<?php

namespace App\Filament\Pages\Ai;

use App\Models\User;
use App\Services\Ai\AiFeature;
use App\Services\Ai\AiManager;
use App\Services\Ai\AiSettings;
use App\Services\Ai\PublicChat\FormLinks;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use UnitEnum;

/**
 * Setări Asistent AI: provider, key, models, feature flags, prices, budgets, public widget limits, privacy.
 *
 * The API key is write-only: it is never loaded into the form (so it never reaches the browser) and is stored
 * encrypted. Leaving the field empty keeps the saved key.
 *
 * @property-read Schema $form
 */
class AiSettingsPage extends Page
{
    protected static ?string $slug = 'ai/setari';

    protected static string|UnitEnum|null $navigationGroup = 'Asistent AI';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static ?int $navigationSort = 50;

    protected static ?string $navigationLabel = 'Setări AI';

    protected static ?string $title = 'Setări Asistent AI';

    protected string $view = 'filament.ai.settings';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    /** Simple settings: form field => [settings key, type]. */
    public const FIELDS = [
        'enabled' => ['ai.enabled', 'bool'],
        'provider' => ['ai.provider', 'string'],
        'model' => ['ai.model', 'string'],
        'model_public' => ['ai.model_public', 'string'],
        'model_admin' => ['ai.model_admin', 'string'],
        'base_url' => ['ai.base_url', 'string'],
        'max_tokens' => ['ai.max_tokens', 'int'],
        'temperature' => ['ai.temperature', 'float'],
        'effort' => ['ai.effort', 'string'],
        'timeout' => ['ai.timeout', 'int'],
        'public_assistant_enabled' => ['ai.public_assistant_enabled', 'bool'],
        'admin_assistant_enabled' => ['ai.admin_assistant_enabled', 'bool'],
        'photo_analysis_enabled' => ['ai.photo_analysis_enabled', 'bool'],
        'document_extraction_enabled' => ['ai.document_extraction_enabled', 'bool'],
        'b2b_drafts_enabled' => ['ai.b2b_drafts_enabled', 'bool'],
        'email_drafts_enabled' => ['ai.email_drafts_enabled', 'bool'],
        'blog_drafts_enabled' => ['ai.blog_drafts_enabled', 'bool'],
        'price_input_per_million' => ['ai.price_input_per_million', 'float'],
        'price_output_per_million' => ['ai.price_output_per_million', 'float'],
        'currency' => ['ai.currency', 'string'],
        'daily_token_budget' => ['ai.daily_token_budget', 'int'],
        'daily_budget' => ['ai.daily_budget', 'float'],
        'monthly_token_budget' => ['ai.monthly_token_budget', 'int'],
        'monthly_budget' => ['ai.monthly_budget', 'float'],
        'user_daily_token_budget' => ['ai.user_daily_token_budget', 'int'],
        'user_daily_budget' => ['ai.user_daily_budget', 'float'],
        'user_monthly_token_budget' => ['ai.user_monthly_token_budget', 'int'],
        'user_monthly_budget' => ['ai.user_monthly_budget', 'float'],
        'widget_enabled' => ['ai.widget_enabled', 'bool'],
        'conversation_message_cap' => ['ai.conversation_message_cap', 'int'],
        'public_rate_per_minute' => ['ai.public_rate_per_minute', 'int'],
        'public_rate_per_hour' => ['ai.public_rate_per_hour', 'int'],
        'public_starts_per_hour' => ['ai.public_starts_per_hour', 'int'],
        'public_max_input_chars' => ['ai.public_max_input_chars', 'int'],
        'photo_max_kb' => ['ai.photo_max_kb', 'int'],
        'photo_max_per_conversation' => ['ai.photo_max_per_conversation', 'int'],
        'privacy_url' => ['ai.privacy_url', 'string'],
        'send_pii' => ['ai.send_pii', 'bool'],
        'refusal_fallback' => ['ai.refusal_fallback', 'bool'],
    ];

    public static function canAccess(): bool
    {
        $user = Filament::auth()->user();

        return $user !== null && ($user->can('settings.manage') || $user->can('ai_assistant.update'));
    }

    public function mount(): void
    {
        $this->form->fill($this->currentState());
    }

    /**
     * @return array<string, mixed>
     */
    protected function currentState(): array
    {
        $settings = app(AiSettings::class);
        $state = [];

        foreach (self::FIELDS as $field => [$key, $type]) {
            $value = $settings->get($key);
            $state[$field] = $type === 'bool' ? filter_var($value, FILTER_VALIDATE_BOOLEAN) : $value;
        }

        $urls = settings('ai.intent_urls');
        $urls = is_array($urls) ? $urls : FormLinks::DEFAULTS;

        foreach (FormLinks::KEYS as $key) {
            $state['intent_url_'.$key] = $urls[$key] ?? null;
        }

        $budgets = settings('ai.feature_budgets');
        $state['feature_budgets'] = [];

        foreach (is_array($budgets) ? $budgets : [] as $feature => $limits) {
            $state['feature_budgets'][] = ['feature' => $feature] + (array) $limits;
        }

        $state['handoff_recipients'] = array_values(array_map('intval', (array) settings('ai.handoff_recipients', [])));
        $state['api_key'] = null; // never sent to the browser

        return $state;
    }

    public function form(Schema $schema): Schema
    {
        $limit = fn (string $name, string $label, bool $decimal = false): TextInput => TextInput::make($name)
            ->label($label)
            ->numeric()
            ->minValue(0)
            ->step($decimal ? 0.01 : 1)
            ->placeholder('fără limită');

        return $schema
            ->statePath('data')
            ->components([
                Section::make('Furnizor și model')
                    ->description('Fără furnizor și cheie API, aplicația funcționează complet fără AI: chatul de pe site răspunde din baza de cunoștințe, iar modulele folosesc șabloane.')
                    ->columns(2)
                    ->schema([
                        Toggle::make('enabled')
                            ->label('AI activ (comutator general)')
                            ->helperText('Oprit = niciun apel către furnizor, din nicio funcție.')
                            ->columnSpanFull(),
                        Select::make('provider')
                            ->label('Furnizor')
                            ->options([
                                AiSettings::PROVIDER_ANTHROPIC => 'Anthropic (Claude)',
                                AiSettings::PROVIDER_OPENAI_COMPATIBLE => 'Compatibil OpenAI (URL propriu)',
                            ])
                            ->live(),
                        TextInput::make('api_key')
                            ->label('Cheie API')
                            ->password()
                            ->autocomplete('new-password')
                            ->maxLength(500)
                            ->placeholder(fn (): string => app(AiSettings::class)->hasApiKey() ? 'Cheie salvată – completați doar pentru a o înlocui' : 'Nicio cheie salvată')
                            ->helperText('Se stochează criptat pe server. Nu este afișată niciodată și nu ajunge în browser.'),
                        TextInput::make('base_url')
                            ->label('URL de bază API')
                            ->url()
                            ->maxLength(255)
                            ->placeholder(fn (Get $get): string => $get('provider') === AiSettings::PROVIDER_OPENAI_COMPATIBLE ? 'https://exemplu.ro/v1' : 'implicit: https://api.anthropic.com')
                            ->required(fn (Get $get): bool => $get('provider') === AiSettings::PROVIDER_OPENAI_COMPATIBLE)
                            ->rule('starts_with:https://,http://localhost,http://127.0.0.1')
                            ->validationMessages(['starts_with' => 'URL-ul trebuie să folosească https://.']),
                        TextInput::make('model')
                            ->label('Model implicit')
                            ->maxLength(128)
                            ->placeholder(fn (Get $get): string => $get('provider') === AiSettings::PROVIDER_OPENAI_COMPATIBLE ? 'numele modelului' : 'implicit: '.AiSettings::DEFAULT_ANTHROPIC_MODEL)
                            ->required(fn (Get $get): bool => $get('provider') === AiSettings::PROVIDER_OPENAI_COMPATIBLE),
                        TextInput::make('model_public')
                            ->label('Model pentru chatul public')
                            ->maxLength(128)
                            ->placeholder('același cu modelul implicit'),
                        TextInput::make('model_admin')
                            ->label('Model pentru asistentul CRM')
                            ->maxLength(128)
                            ->placeholder('același cu modelul implicit'),
                        TextInput::make('max_tokens')
                            ->label('Tokeni maximi per răspuns')
                            ->numeric()->integer()->minValue(256)->maxValue(32000)->required(),
                        Select::make('effort')
                            ->label('Efort de raționament (Anthropic)')
                            ->options(['low' => 'Redus (rapid, ieftin)', 'medium' => 'Mediu', 'high' => 'Ridicat'])
                            ->required()
                            ->selectablePlaceholder(false),
                        TextInput::make('temperature')
                            ->label('Temperatură')
                            ->numeric()->minValue(0)->maxValue(2)->step(0.1)
                            ->placeholder('implicită')
                            ->helperText('Folosită doar de furnizorii compatibili OpenAI. Modelele Claude actuale nu acceptă acest parametru, deci nu este trimis.'),
                        TextInput::make('timeout')
                            ->label('Timp maxim de așteptare (secunde)')
                            ->numeric()->integer()->minValue(5)->maxValue(120)->required()
                            ->helperText('La eroare temporară se face o singură reîncercare.'),
                    ]),

                Section::make('Funcții')
                    ->description('Fiecare funcție poate fi oprită separat.')
                    ->columns(2)
                    ->schema([
                        Toggle::make('public_assistant_enabled')->label(AiFeature::label(AiFeature::PUBLIC_ASSISTANT)),
                        Toggle::make('admin_assistant_enabled')->label(AiFeature::label(AiFeature::ADMIN_ASSISTANT)),
                        Toggle::make('photo_analysis_enabled')
                            ->label(AiFeature::label(AiFeature::PHOTO_ANALYSIS))
                            ->helperText('Vizitatorii pot trimite o fotografie în chat. Răspunsul este mereu însoțit de avertismentul că este doar orientativ.'),
                        Toggle::make('document_extraction_enabled')->label(AiFeature::label(AiFeature::DOCUMENT_EXTRACTION)),
                        Toggle::make('b2b_drafts_enabled')->label(AiFeature::label(AiFeature::B2B_DRAFTS)),
                        Toggle::make('email_drafts_enabled')->label(AiFeature::label(AiFeature::EMAIL_DRAFTS)),
                        Toggle::make('blog_drafts_enabled')->label(AiFeature::label(AiFeature::BLOG_DRAFTS)),
                    ]),

                Section::make('Prețuri și limite')
                    ->description('Costul estimat se calculează din tokenii raportați de furnizor și prețurile de mai jos. Când o limită este atinsă, apelurile sunt refuzate până la resetare.')
                    ->columns(4)
                    ->schema([
                        TextInput::make('price_input_per_million')
                            ->label('Preț / 1M tokeni intrare')
                            ->numeric()->minValue(0)->step(0.0001)
                            ->placeholder('implicit '.AiSettings::DEFAULT_PRICE_INPUT.' pentru '.AiSettings::DEFAULT_ANTHROPIC_MODEL),
                        TextInput::make('price_output_per_million')
                            ->label('Preț / 1M tokeni ieșire')
                            ->numeric()->minValue(0)->step(0.0001)
                            ->placeholder('implicit '.AiSettings::DEFAULT_PRICE_OUTPUT.' pentru '.AiSettings::DEFAULT_ANTHROPIC_MODEL),
                        TextInput::make('currency')->label('Monedă')->maxLength(8)->required(),
                        TextInput::make('conversation_message_cap')
                            ->label('Mesaje maxime / conversație publică')
                            ->numeric()->integer()->minValue(1)->maxValue(200)->required(),

                        $limit('daily_token_budget', 'Global: tokeni / zi'),
                        $limit('daily_budget', 'Global: cost / zi', true),
                        $limit('monthly_token_budget', 'Global: tokeni / lună'),
                        $limit('monthly_budget', 'Global: cost / lună', true),

                        $limit('user_daily_token_budget', 'Per utilizator admin: tokeni / zi'),
                        $limit('user_daily_budget', 'Per utilizator admin: cost / zi', true),
                        $limit('user_monthly_token_budget', 'Per utilizator admin: tokeni / lună'),
                        $limit('user_monthly_budget', 'Per utilizator admin: cost / lună', true),

                        Repeater::make('feature_budgets')
                            ->label('Limite per funcție')
                            ->columnSpanFull()
                            ->columns(5)
                            ->defaultItems(0)
                            ->addActionLabel('Adaugă limită pentru o funcție')
                            ->schema([
                                Select::make('feature')
                                    ->label('Funcție')
                                    ->options(fn (): array => collect(AiFeature::all())->mapWithKeys(fn (string $f): array => [$f => AiFeature::label($f)])->all())
                                    ->required()
                                    ->distinct(),
                                $limit('daily_tokens', 'Tokeni / zi'),
                                $limit('daily_cost', 'Cost / zi', true),
                                $limit('monthly_tokens', 'Tokeni / lună'),
                                $limit('monthly_cost', 'Cost / lună', true),
                            ]),
                    ]),

                Section::make('Chat public (widget)')
                    ->columns(3)
                    ->schema([
                        Toggle::make('widget_enabled')
                            ->label('Afișează fereastra de chat pe site')
                            ->helperText('Funcționează și fără AI: caută în baza de cunoștințe și colectează date de contact.')
                            ->columnSpanFull(),
                        TextInput::make('public_rate_per_minute')->label('Mesaje / minut / conversație')->numeric()->integer()->minValue(1)->maxValue(60)->required(),
                        TextInput::make('public_rate_per_hour')->label('Mesaje / oră / vizitator')->numeric()->integer()->minValue(1)->maxValue(1000)->required(),
                        TextInput::make('public_starts_per_hour')->label('Conversații noi / oră / vizitator')->numeric()->integer()->minValue(1)->maxValue(200)->required(),
                        TextInput::make('public_max_input_chars')->label('Lungime maximă mesaj (caractere)')->numeric()->integer()->minValue(50)->maxValue(4000)->required(),
                        TextInput::make('photo_max_kb')->label('Mărime maximă fotografie (KB)')->numeric()->integer()->minValue(256)->maxValue(15360)->required(),
                        TextInput::make('photo_max_per_conversation')->label('Fotografii / conversație')->numeric()->integer()->minValue(1)->maxValue(20)->required(),
                        ...array_map(
                            fn (string $key): TextInput => TextInput::make('intent_url_'.$key)
                                ->label('Link „'.__('ai.forms.'.$key).'”')
                                ->maxLength(255)
                                ->helperText('Cale de pe site (ex.: '.FormLinks::DEFAULTS[$key].'). Gol = asistentul nu propune acest formular.')
                                ->rule(fn (): \Closure => function (string $attribute, mixed $value, \Closure $fail): void {
                                    if (filled($value) && (new FormLinks)->safeUrl($value) === null) {
                                        $fail('Introduceți o cale de pe site care începe cu „/” sau un URL de pe domeniul propriu.');
                                    }
                                }),
                            FormLinks::KEYS,
                        ),
                        TextInput::make('privacy_url')
                            ->label('Link politică de confidențialitate')
                            ->maxLength(255)
                            ->helperText('Afișat lângă bifa de informare din formularul de contact al chatului.'),
                        Select::make('handoff_recipients')
                            ->label('Cine este notificat când un vizitator cere un operator')
                            ->multiple()
                            ->options(fn (): array => User::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all())
                            ->helperText('Gol = toți utilizatorii activi cu permisiunea „Asistent AI: modificare”.')
                            ->columnSpan(2),
                    ]),

                Section::make('Date personale')
                    ->schema([
                        Toggle::make('send_pii')
                            ->label('Trimite date personale către furnizorul AI')
                            ->helperText('Oprit (recomandat): numele, e-mailurile, telefoanele, numerele de înmatriculare și seriile de șasiu sunt înlocuite cu marcaje (ex. [NUME_1]) înainte de trimitere și restaurate în răspuns.'),
                        Toggle::make('refusal_fallback')
                            ->label('Model de rezervă la refuz (Anthropic)')
                            ->helperText('Dacă modelul refuză o cerere din motive de siguranță, furnizorul reîncearcă automat pe un model de rezervă.'),
                    ]),
            ]);
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);

        $data = $this->form->getState();
        $store = settings();
        $changed = [];

        foreach (self::FIELDS as $field => [$key, $type]) {
            $value = $data[$field] ?? null;

            $value = match ($type) {
                'bool' => (bool) $value,
                'int' => is_numeric($value) ? (int) $value : null,
                'float' => is_numeric($value) ? (float) $value : null,
                default => is_string($value) && trim($value) !== '' ? trim($value) : null,
            };

            if ($store->get($key) !== $value) {
                $changed[] = $key;
            }

            $store->set($key, $value, false);
        }

        $urls = [];

        foreach (FormLinks::KEYS as $key) {
            $urls[$key] = filled($data['intent_url_'.$key] ?? null) ? trim((string) $data['intent_url_'.$key]) : null;
        }

        $store->set('ai.intent_urls', $urls, false);

        $budgets = [];

        foreach ((array) ($data['feature_budgets'] ?? []) as $row) {
            if (! in_array($row['feature'] ?? null, AiFeature::all(), true)) {
                continue;
            }

            $budgets[$row['feature']] = [
                'daily_tokens' => is_numeric($row['daily_tokens'] ?? null) ? (int) $row['daily_tokens'] : null,
                'daily_cost' => is_numeric($row['daily_cost'] ?? null) ? (float) $row['daily_cost'] : null,
                'monthly_tokens' => is_numeric($row['monthly_tokens'] ?? null) ? (int) $row['monthly_tokens'] : null,
                'monthly_cost' => is_numeric($row['monthly_cost'] ?? null) ? (float) $row['monthly_cost'] : null,
            ];
        }

        $store->set('ai.feature_budgets', $budgets, false);
        $store->set('ai.handoff_recipients', array_values(array_map('intval', (array) ($data['handoff_recipients'] ?? []))), false);

        // Write-only secret: stored encrypted, only when a new value was typed.
        if (filled($data['api_key'] ?? null)) {
            $store->setEncrypted('ai.api_key', trim((string) $data['api_key']));
            $changed[] = 'ai.api_key';
        }

        // Key names only – never values.
        audit('ai.settings_updated', null, ['changed' => $changed]);

        $this->form->fill($this->currentState());

        Notification::make()->title('Setările au fost salvate.')->success()->send();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('testConnection')
                ->label('Testează conexiunea')
                ->icon('heroicon-o-signal')
                ->color('gray')
                ->authorize(fn (): bool => static::canAccess())
                ->action(function (): void {
                    $result = app(AiManager::class)->testConnection();

                    if ($result->ok) {
                        Notification::make()
                            ->title('Conexiune reușită')
                            ->body('Model: '.($result->meta['model'] ?? '—').' · tokeni: '.$result->tokensIn.' intrare / '.$result->tokensOut.' ieșire.')
                            ->success()
                            ->send();

                        return;
                    }

                    Notification::make()->title('Conexiunea a eșuat')->body($result->error)->danger()->persistent()->send();
                }),

            Action::make('removeKey')
                ->label('Șterge cheia API')
                ->icon('heroicon-o-trash')
                ->color('danger')
                ->visible(fn (): bool => app(AiSettings::class)->hasApiKey())
                ->authorize(fn (): bool => static::canAccess())
                ->requiresConfirmation()
                ->modalDescription('Toate funcțiile AI vor trece în modul fără AI până la introducerea unei chei noi.')
                ->action(function (): void {
                    settings()->setEncrypted('ai.api_key', null);
                    audit('ai.settings_updated', null, ['changed' => ['ai.api_key'], 'removed' => true]);

                    Notification::make()->title('Cheia API a fost ștearsă.')->success()->send();
                }),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $manager = app(AiManager::class);

        return [
            'configured' => $manager->isConfigured(),
            'hasCredentials' => $manager->hasCredentials(),
            'hasKey' => app(AiSettings::class)->hasApiKey(),
        ];
    }
}
