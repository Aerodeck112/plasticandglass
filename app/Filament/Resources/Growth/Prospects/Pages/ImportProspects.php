<?php

namespace App\Filament\Resources\Growth\Prospects\Pages;

use App\Filament\Resources\Growth\Concerns\CsvInput;
use App\Filament\Resources\Growth\Prospects\ProspectResource;
use App\Models\Prospect;
use App\Services\Prospecting\CsvProspectImporter;
use App\Services\Prospecting\ProspectCandidate;
use App\Services\Prospecting\ProspectScorer;
use App\Services\Prospecting\Support\CsvReader;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Prospecte → Importă CSV: upload/paste → map the columns → preview with validation → import. The CSV content is
 * kept server-side (cache, 30 minutes) between the steps – it never travels back to the browser.
 */
class ImportProspects extends Page
{
    protected static string $resource = ProspectResource::class;

    protected string $view = 'filament.growth.import-prospects';

    protected static ?string $title = 'Importă prospecte din CSV';

    public const FIELD_LABELS = [
        'company_name' => 'Denumire companie',
        'legal_name' => 'Denumire juridică',
        'cui' => 'CUI',
        'website' => 'Site web',
        'industry' => 'Domeniu de activitate',
        'locality' => 'Localitate',
        'county' => 'Județ',
        'address' => 'Adresă',
        'general_email' => 'E-mail general',
        'phone' => 'Telefon',
    ];

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public ?string $importToken = null;

    /** @var array<int, string> */
    public array $header = [];

    /** @var array<string, int>|null */
    public ?array $result = null;

    public static function canAccess(array $parameters = []): bool
    {
        return ProspectResource::userCan('create');
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);

        $this->form->fill();
    }

    public function form(Schema $schema): Schema
    {
        $mapping = [];

        foreach (ProspectCandidate::FIELDS as $field) {
            $mapping[] = Select::make('mapping.'.$field)->label(self::FIELD_LABELS[$field])
                ->options(fn (): array => array_combine($this->header, $this->header))
                ->required($field === 'company_name')
                ->placeholder('– nu se importă –');
        }

        return $schema->statePath('data')->components([
            Section::make('1. Fișierul')
                ->description('Prima linie trebuie să conțină numele coloanelor. Se importă doar date la nivel de companie; adresele de e-mail nominale (ale persoanelor) sunt ignorate automat.')
                ->visible(fn (): bool => $this->importToken === null)
                ->schema([
                    ...CsvInput::fields('Separator virgulă sau punct și virgulă. Maximum '.CsvReader::MAX_ROWS.' de rânduri.'),
                    TextInput::make('source_note')->label('Sursa datelor (adresa paginii publice sau descriere)')->required()->maxLength(500)
                        ->helperText('De exemplu adresa listei publice din care provin datele. Este salvată la fiecare prospect ca proveniență.'),
                ]),
            Section::make('2. Corespondența coloanelor')
                ->visible(fn (): bool => $this->importToken !== null)
                ->columns(2)
                ->schema($mapping),
        ]);
    }

    public function analyze(): void
    {
        abort_unless(static::canAccess(), 403);

        $state = $this->form->getState();
        $content = CsvInput::content($state);

        if ($content === null) {
            Notification::make()->title('Fișierul este gol sau nu a putut fi citit.')->danger()->send();

            return;
        }

        $parsed = CsvReader::parse($content);

        if ($parsed['header'] === [] || $parsed['rows'] === []) {
            Notification::make()->title('Fișierul nu conține un antet și cel puțin un rând de date.')->danger()->send();

            return;
        }

        $this->importToken = Str::random(40);
        Cache::put($this->cacheKey(), ['content' => $content, 'source' => (string) $state['source_note'], 'user' => auth()->id()], now()->addMinutes(30));

        $this->header = array_values(array_map('strval', $parsed['header']));
        $this->result = null;
        $this->data['mapping'] = app(CsvProspectImporter::class)->guessMapping($this->header);
        $this->data['file'] = null;
        $this->data['content'] = null;
    }

    /**
     * @return array{rows: array<int, array{line: int, data: array<string, ?string>, errors: array<int, string>}>, valid: int, invalid: int, truncated: bool}|null
     */
    public function preview(): ?array
    {
        $stored = $this->stored();

        return $stored ? app(CsvProspectImporter::class)->preview($stored['content'], $this->mapping()) : null;
    }

    public function import(): void
    {
        abort_unless(static::canAccess(), 403);

        $stored = $this->stored();

        if (! $stored) {
            $this->restart();
            Notification::make()->title('Sesiunea de import a expirat. Încărcați din nou fișierul.')->warning()->send();

            return;
        }

        $mapping = $this->mapping();

        if (blank($mapping['company_name'] ?? null)) {
            Notification::make()->title('Alegeți coloana care conține denumirea companiei.')->danger()->send();

            return;
        }

        $before = (int) Prospect::query()->max('id');
        $stats = app(CsvProspectImporter::class)->import($stored['content'], $mapping, 'csv', $stored['source'] ?: null);

        $scorer = app(ProspectScorer::class);
        Prospect::query()->where('id', '>', $before)->where('source_key', 'csv')->orderBy('id')
            ->chunkById(200, fn ($prospects) => $prospects->each(fn (Prospect $p) => $scorer->apply($p)));

        audit('prospects.imported', null, $stats);
        Cache::forget($this->cacheKey());

        $this->importToken = null;
        $this->header = [];
        $this->result = $stats;
        $this->form->fill();

        Notification::make()->title('Import încheiat: '.$stats['created'].' prospecte noi.')->success()->send();
    }

    public function restart(): void
    {
        if ($this->importToken) {
            Cache::forget($this->cacheKey());
        }

        $this->importToken = null;
        $this->header = [];
        $this->form->fill();
    }

    /**
     * @return array<string, ?string>
     */
    protected function mapping(): array
    {
        $mapping = [];

        foreach (ProspectCandidate::FIELDS as $field) {
            $column = $this->data['mapping'][$field] ?? null;
            $mapping[$field] = is_string($column) && in_array($column, $this->header, true) ? $column : null;
        }

        return $mapping;
    }

    /**
     * @return array{content: string, source: string, user: int|null}|null
     */
    protected function stored(): ?array
    {
        if (! $this->importToken) {
            return null;
        }

        $stored = Cache::get($this->cacheKey());

        // The token is bound to the user who uploaded the file.
        return is_array($stored) && ($stored['user'] ?? null) === auth()->id() ? $stored : null;
    }

    protected function cacheKey(): string
    {
        return 'growth:prospect-import:'.hash('sha256', (string) $this->importToken);
    }
}
