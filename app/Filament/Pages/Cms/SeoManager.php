<?php

namespace App\Filament\Pages\Cms;

use App\Filament\Resources\Cms\Components\MediaPicker;
use App\Filament\Resources\Cms\PageResource;
use App\Filament\Resources\Cms\PortfolioItemResource;
use App\Filament\Resources\Cms\PostResource;
use App\Filament\Resources\Cms\ServiceResource;
use App\Filament\Resources\Cms\Support\CmsFields;
use App\Models\Page as CmsPage;
use App\Models\PortfolioItem;
use App\Models\Post;
use App\Models\Service;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * SEO Manager: one list with every SEO-able record (pages, services, blog posts, portfolio), the length of its
 * title / description, missing / duplicate warnings and in-place editing of the SEO fields; plus the global SEO
 * settings (settings group `seo`, read by App\Services\Seo).
 */
class SeoManager extends Page
{
    /** type key => [label, model, admin resource]. */
    public const TYPES = [
        'page' => ['Pagină', CmsPage::class, PageResource::class],
        'service' => ['Serviciu', Service::class, ServiceResource::class],
        'post' => ['Articol', Post::class, PostResource::class],
        'portfolio' => ['Portofoliu', PortfolioItem::class, PortfolioItemResource::class],
    ];

    public const TITLE_MIN = 30;

    public const TITLE_MAX = 60;

    public const DESCRIPTION_MIN = 70;

    public const DESCRIPTION_MAX = 160;

    /** Global settings edited here: key (without the "seo." prefix) => default. */
    public const SETTINGS = [
        'title_suffix' => null,
        'default_meta_title' => null,
        'default_meta_description' => null,
        'default_og_image_media_id' => null,
        'discourage_indexing' => false,
        'google_site_verification' => null,
        'bing_site_verification' => null,
        'facebook_domain_verification' => null,
        'area_served' => null,
        'aggregate_rating_enabled' => false,
        'llms_txt_enabled' => true,
        'robots_extra_disallow' => [],
    ];

    protected static string|UnitEnum|null $navigationGroup = 'SEO';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-magnifying-glass';

    protected static ?string $navigationLabel = 'SEO Manager';

    protected static ?string $title = 'SEO Manager';

    protected static ?string $slug = 'seo/manager';

    protected static ?int $navigationSort = 10;

    protected string $view = 'filament.cms.seo-manager';

    #[Url]
    public string $type = 'all';

    #[Url]
    public bool $onlyIssues = false;

    #[Url]
    public string $search = '';

    public static function canAccess(): bool
    {
        return self::userCan('view');
    }

    public static function userCan(string $ability): bool
    {
        return (bool) Filament::auth()->user()?->can('seo.'.$ability);
    }

    /**
     * Every SEO-able record with lengths and warnings, filtered by the current type / search / "only issues".
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function getRows(): Collection
    {
        $rows = collect();

        foreach (self::TYPES as $type => [$label, $model, $resource]) {
            foreach ($model::query()->orderBy('title')->get() as $record) {
                $title = (string) $record->seoTitle();
                $description = (string) $record->seoDescription();

                $rows->push([
                    'key' => $type.'-'.$record->getKey(),
                    'type' => $type,
                    'type_label' => $label,
                    'id' => $record->getKey(),
                    'name' => (string) $record->title,
                    'published' => $this->isPublished($record),
                    'meta_title' => (string) $record->meta_title,
                    'meta_description' => (string) $record->meta_description,
                    'effective_title' => $title,
                    'effective_description' => $description,
                    'title_length' => mb_strlen($title),
                    'description_length' => mb_strlen($description),
                    'robots' => $record->robots,
                    'edit_url' => $resource::canEdit($record) ? $resource::getUrl('edit', ['record' => $record]) : null,
                    'warnings' => [],
                ]);
            }
        }

        $duplicateTitles = $this->duplicates($rows, 'effective_title');
        $duplicateDescriptions = $this->duplicates($rows, 'effective_description');

        $rows = $rows->map(function (array $row) use ($duplicateTitles, $duplicateDescriptions): array {
            $warnings = [];

            if ($row['meta_title'] === '') {
                $warnings[] = 'Titlu SEO lipsă (se folosește titlul)';
            }

            if ($row['title_length'] > self::TITLE_MAX) {
                $warnings[] = 'Titlu prea lung';
            } elseif ($row['title_length'] > 0 && $row['title_length'] < self::TITLE_MIN) {
                $warnings[] = 'Titlu prea scurt';
            }

            if ($row['meta_description'] === '') {
                $warnings[] = $row['effective_description'] === '' ? 'Descriere lipsă' : 'Descriere SEO lipsă (se folosește rezumatul)';
            }

            if ($row['description_length'] > self::DESCRIPTION_MAX) {
                $warnings[] = 'Descriere prea lungă';
            } elseif ($row['description_length'] > 0 && $row['description_length'] < self::DESCRIPTION_MIN) {
                $warnings[] = 'Descriere prea scurtă';
            }

            if (isset($duplicateTitles[mb_strtolower($row['effective_title'])])) {
                $warnings[] = 'Titlu duplicat';
            }

            if ($row['effective_description'] !== '' && isset($duplicateDescriptions[mb_strtolower($row['effective_description'])])) {
                $warnings[] = 'Descriere duplicată';
            }

            if (str_contains((string) $row['robots'], 'noindex')) {
                $warnings[] = 'Exclusă din indexare (noindex)';
            }

            $row['warnings'] = $warnings;

            return $row;
        });

        $search = mb_strtolower(trim($this->search));

        return $rows
            ->when(isset(self::TYPES[$this->type]), fn (Collection $rows) => $rows->where('type', $this->type))
            ->when($this->onlyIssues, fn (Collection $rows) => $rows->filter(fn (array $row): bool => $row['warnings'] !== []))
            ->when($search !== '', fn (Collection $rows) => $rows->filter(fn (array $row): bool => str_contains(
                mb_strtolower($row['name'].' '.$row['effective_title'].' '.$row['effective_description']),
                $search,
            )))
            ->values();
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return array<string, true> lower-cased values that occur more than once
     */
    protected function duplicates(Collection $rows, string $field): array
    {
        return $rows
            ->map(fn (array $row): string => mb_strtolower((string) $row[$field]))
            ->filter(fn (string $value): bool => $value !== '')
            ->countBy()
            ->filter(fn (int $count): bool => $count > 1)
            ->map(fn (): bool => true)
            ->all();
    }

    protected function isPublished(Model $record): bool
    {
        return $record instanceof Post ? $record->isPublished() : (bool) $record->is_published;
    }

    public static function lengthColor(int $length, int $min, int $max): string
    {
        return CmsFields::lengthColor($length, $min, $max);
    }

    protected function resolveRecord(array $arguments): Model
    {
        $definition = self::TYPES[$arguments['type'] ?? ''] ?? null;

        abort_if($definition === null, 404);

        return $definition[1]::query()->findOrFail($arguments['id'] ?? null);
    }

    /**
     * In-place editing of the SEO fields of one record: mountAction('editSeo', ['type' => 'page', 'id' => 1]).
     */
    public function editSeoAction(): Action
    {
        return Action::make('editSeo')
            ->label('Editează SEO')
            ->icon('heroicon-o-pencil-square')
            ->link()
            ->visible(fn (): bool => self::userCan('update'))
            ->modalHeading(fn (array $arguments): string => 'SEO: '.$this->resolveRecord($arguments)->title)
            ->modalSubmitActionLabel('Salvează')
            ->fillForm(fn (array $arguments): array => $this->resolveRecord($arguments)
                ->only(['meta_title', 'meta_description', 'canonical_url', 'robots', 'og_image_media_id']))
            ->schema(CmsFields::seoFields())
            ->action(function (array $data, array $arguments): void {
                abort_unless(self::userCan('update'), 403);

                $this->resolveRecord($arguments)->update([
                    'meta_title' => filled($data['meta_title'] ?? null) ? trim((string) $data['meta_title']) : null,
                    'meta_description' => filled($data['meta_description'] ?? null) ? trim((string) $data['meta_description']) : null,
                    'canonical_url' => $data['canonical_url'] ?? null ?: null,
                    'robots' => $data['robots'] ?? null ?: null,
                    'og_image_media_id' => $data['og_image_media_id'] ?? null ?: null,
                ]);

                Notification::make()->title('Datele SEO au fost salvate.')->success()->send();
            });
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('settings')
                ->label('Setări SEO globale')
                ->icon('heroicon-o-cog-6-tooth')
                ->visible(fn (): bool => self::userCan('update'))
                ->slideOver()
                ->modalHeading('Setări SEO globale')
                ->modalSubmitActionLabel('Salvează setările')
                ->fillForm(function (): array {
                    $data = [];

                    foreach (self::SETTINGS as $key => $default) {
                        $data[$key] = settings('seo.'.$key, $default);
                    }

                    $data['allow_indexing'] = ! (bool) $data['discourage_indexing'];

                    return $data;
                })
                ->schema([
                    Section::make('Titluri și descrieri implicite')->schema([
                        TextInput::make('title_suffix')
                            ->label('Sufix pentru titluri')
                            ->maxLength(80)
                            ->placeholder(' | '.settings('company.name', config('app.name')))
                            ->helperText('Se adaugă după titlul fiecărei pagini (ex.: „ | Plastic and Glass”). Gol = sufixul implicit cu numele companiei.'),
                        TextInput::make('default_meta_title')
                            ->label('Titlul primei pagini')
                            ->maxLength(255),
                        Textarea::make('default_meta_description')
                            ->label('Descriere implicită')
                            ->rows(3)
                            ->maxLength(500)
                            ->helperText('Folosită când o pagină nu are nici descriere SEO, nici rezumat. Recomandat 120–160 de caractere.'),
                        MediaPicker::make('default_og_image_media_id')
                            ->label('Imagine implicită pentru rețele sociale (Open Graph)')
                            ->helperText('Recomandat 1200 × 630 px, JPG sau PNG.'),
                    ]),
                    Section::make('Indexare')->schema([
                        Toggle::make('allow_indexing')
                            ->label('Permite indexarea site-ului de către motoarele de căutare')
                            ->helperText('Dezactivați doar pe un site de test: toate paginile primesc „noindex”, iar robots.txt blochează accesarea.'),
                        Toggle::make('llms_txt_enabled')
                            ->label('Publică fișierul /llms.txt')
                            ->helperText('Rezumat al site-ului pentru asistenți AI. Este o propunere de standard; nu garantează citirea de către vreun crawler.'),
                    ]),
                    Section::make('robots.txt')->schema([
                        TagsInput::make('robots_extra_disallow')
                            ->label('Căi suplimentare blocate pentru roboți (Disallow)')
                            ->placeholder('/cale + Enter')
                            ->nestedRecursiveRules(['string', 'max:200', 'regex:#^/[\\w\\-./*?=$]*$#'])
                            ->validationMessages(['*.regex' => 'Fiecare cale trebuie să înceapă cu „/” și să conțină doar litere, cifre și - _ . / * ? = $.'])
                            ->helperText('Opțional. Zona de administrare și paginile private sunt deja blocate automat.'),
                    ]),
                    Section::make('Verificarea proprietății')->schema([
                        TextInput::make('google_site_verification')->label('Cod Google Search Console')->maxLength(128)
                            ->regex('/^[A-Za-z0-9_\-]+$/')->validationMessages(['regex' => 'Introduceți doar codul (valoarea atributului content), fără eticheta <meta>.']),
                        TextInput::make('bing_site_verification')->label('Cod Bing Webmaster Tools')->maxLength(128)
                            ->regex('/^[A-Za-z0-9_\-]+$/')->validationMessages(['regex' => 'Introduceți doar codul (valoarea atributului content), fără eticheta <meta>.']),
                        TextInput::make('facebook_domain_verification')->label('Cod verificare domeniu Meta (Facebook)')->maxLength(128)
                            ->regex('/^[A-Za-z0-9_\-]+$/')->validationMessages(['regex' => 'Introduceți doar codul (valoarea atributului content), fără eticheta <meta>.']),
                    ]),
                    Section::make('Date structurate (schema.org – organizație)')->schema([
                        TextInput::make('area_served')
                            ->label('Zona deservită')
                            ->maxLength(255)
                            ->helperText('Ex.: localitatea sau județul în care lucrați efectiv. Gol = orașul din datele companiei.'),
                        Toggle::make('aggregate_rating_enabled')
                            ->label('Include nota medie a recenziilor în datele structurate')
                            ->helperText('Se calculează exclusiv din recenziile reale, verificate și publicate din modulul Recenzii. Lăsați dezactivat dacă nu aveți astfel de recenzii.'),
                    ]),
                ])
                ->action(function (array $data): void {
                    abort_unless(self::userCan('update'), 403);

                    $data['discourage_indexing'] = ! ($data['allow_indexing'] ?? true);

                    foreach (self::SETTINGS as $key => $default) {
                        $value = $data[$key] ?? null;

                        if (is_array($default)) {
                            $value = array_values(array_unique(array_filter(array_map(fn ($item): string => trim((string) $item), (array) $value), fn (string $item): bool => $item !== '')));
                        } elseif (is_bool($default)) {
                            $value = (bool) $value;
                        } elseif (is_string($value)) {
                            $value = trim($value) === '' ? null : ($key === 'title_suffix' ? $value : trim($value));
                        }

                        settings()->set('seo.'.$key, $value);
                    }

                    audit('seo.settings_updated', null, ['keys' => array_keys(self::SETTINGS)]);
                    Notification::make()->title('Setările SEO au fost salvate.')->success()->send();
                }),
        ];
    }
}
