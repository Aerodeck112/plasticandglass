<?php

namespace App\Filament\Resources\Cms;

use App\Filament\Resources\Cms\Components\MediaPicker;
use App\Filament\Resources\Cms\Support\CmsFields;
use App\Filament\Resources\Cms\Support\CmsTable;
use App\Models\Page;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Builder;
use Filament\Forms\Components\Builder\Block;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class PageResource extends CmsResource
{
    protected static ?string $model = Page::class;

    protected static string $permissionModule = 'pages';

    protected static ?string $slug = 'cms/pages';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-document-text';

    protected static ?int $navigationSort = 10;

    protected static ?string $recordTitleAttribute = 'title';

    protected static ?string $modelLabel = 'pagină';

    protected static ?string $pluralModelLabel = 'pagini';

    protected static ?string $navigationLabel = 'Pagini';

    public const TEMPLATES = [
        'default' => 'Standard',
        'wide' => 'Lățime completă',
        'legal' => 'Document legal',
        'contact' => 'Contact',
    ];

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Tabs::make('page')->tabs([
                Tab::make('Conținut')->icon('heroicon-o-document-text')->schema([
                    CmsFields::title(),
                    CmsFields::slug(),
                    Textarea::make('excerpt')
                        ->label('Rezumat')
                        ->rows(3)
                        ->maxLength(1000)
                        ->helperText('Text scurt folosit în liste și ca descriere SEO implicită.'),
                    CmsFields::richText(),
                ]),
                Tab::make('Blocuri structurate')->icon('heroicon-o-squares-2x2')->schema([
                    self::blocksBuilder(),
                ]),
                Tab::make('Publicare')->icon('heroicon-o-eye')->schema([
                    Select::make('template')
                        ->label('Șablon')
                        ->options(self::TEMPLATES)
                        ->default('default')
                        ->required()
                        ->native(false),
                    Toggle::make('is_published')
                        ->label('Publicată')
                        ->helperText('Paginile nepublicate nu sunt vizibile pe site.'),
                    DateTimePicker::make('published_at')
                        ->label('Data publicării')
                        ->seconds(false)
                        ->helperText('Opțional: pagina devine vizibilă abia de la această dată.'),
                    Section::make('Informații legale')->schema([
                        Toggle::make('is_legal')
                            ->label('Pagină cu caracter juridic')
                            ->helperText('Termeni și condiții, politica de confidențialitate, politica de cookie-uri etc.')
                            ->live(),
                        Toggle::make('needs_legal_review')
                            ->label('Necesită validare juridică')
                            ->helperText('Bifați cât timp textul NU a fost verificat de un jurist / de reprezentantul companiei. Pagina este marcată vizibil în administrare.'),
                    ]),
                ]),
                CmsFields::seoTab(),
            ])->persistTabInQueryString(),
        ]);
    }

    /**
     * Optional structured blocks. Stored in `pages.blocks` as [{"type": "...", "data": {...}}, …].
     */
    public static function blocksBuilder(): Builder
    {
        return Builder::make('blocks')
            ->label('Blocuri')
            ->helperText('Opțional. Blocurile se afișează sub conținutul principal, în ordinea de aici.')
            ->addActionLabel('Adaugă bloc')
            ->collapsible()
            ->reorderableWithButtons()
            ->blocks([
                Block::make('text')->label('Text')->icon('heroicon-o-bars-3-bottom-left')->schema([
                    TextInput::make('heading')->label('Titlu')->maxLength(255),
                    CmsFields::richText('html', 'Text'),
                ]),
                Block::make('image')->label('Imagine')->icon('heroicon-o-photo')->schema([
                    MediaPicker::make('media_id')->label('Imagine')->required(),
                    TextInput::make('caption')->label('Legendă')->maxLength(255),
                ]),
                Block::make('cta')->label('Îndemn la acțiune')->icon('heroicon-o-cursor-arrow-rays')->schema([
                    TextInput::make('heading')->label('Titlu')->required()->maxLength(255),
                    Textarea::make('text')->label('Text')->rows(2)->maxLength(1000),
                    TextInput::make('button_label')->label('Text buton')->maxLength(80),
                    TextInput::make('button_url')->label('Link buton')->maxLength(500)
                        ->rule('regex:/^(https?:\/\/|\/|#|tel:|mailto:)[^\s]*$/i'),
                ]),
                Block::make('faq')->label('Întrebări și răspunsuri')->icon('heroicon-o-question-mark-circle')->schema([
                    TextInput::make('heading')->label('Titlu')->maxLength(255),
                    Repeater::make('items')->label('Întrebări')->addActionLabel('Adaugă întrebare')->schema([
                        TextInput::make('question')->label('Întrebare')->required()->maxLength(500),
                        Textarea::make('answer')->label('Răspuns')->required()->rows(3),
                    ])->minItems(1),
                ]),
                Block::make('gallery')->label('Galerie de imagini')->icon('heroicon-o-rectangle-stack')->schema([
                    TextInput::make('heading')->label('Titlu')->maxLength(255),
                    MediaPicker::make('media_ids')->label('Imagini')->multiple()->required(),
                ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('title')->label('Titlu')->searchable()->sortable()->wrap()
                    ->description(fn (Page $record): string => '/'.$record->slug),
                TextColumn::make('legal_state')
                    ->label('Juridic')
                    ->badge()
                    ->getStateUsing(fn (Page $record): ?string => match (true) {
                        $record->needs_legal_review => 'Necesită validare juridică',
                        $record->is_legal => 'Pagină legală',
                        default => null,
                    })
                    ->color(fn (?string $state): string => $state === 'Necesită validare juridică' ? 'danger' : 'gray'),
                TextColumn::make('template')->label('Șablon')
                    ->formatStateUsing(fn (?string $state): string => self::TEMPLATES[$state] ?? (string) $state)
                    ->toggleable(isToggledHiddenByDefault: true),
                IconColumn::make('is_published')->label('Publicată')->boolean()->sortable(),
                TextColumn::make('published_at')->label('Data publicării')->dateTime(CmsTable::DATE_FORMAT)->sortable()->toggleable(),
                CmsTable::updatedAt(),
            ])
            ->defaultSort('title')
            ->filters([
                TernaryFilter::make('is_published')->label('Publicată'),
                TernaryFilter::make('is_legal')->label('Pagină legală'),
                TernaryFilter::make('needs_legal_review')->label('Necesită validare juridică'),
            ])
            ->recordActions([
                Action::make('publish')
                    ->label('Publică')
                    ->icon('heroicon-o-eye')
                    ->color('success')
                    ->visible(fn (Page $record): bool => ! $record->is_published && self::userCan('update'))
                    ->requiresConfirmation()
                    ->modalDescription(fn (Page $record): ?string => $record->needs_legal_review
                        ? 'Atenție: pagina este marcată „necesită validare juridică”. Publicați-o doar dacă textul a fost verificat.'
                        : null)
                    ->action(function (Page $record): void {
                        abort_unless(self::userCan('update'), 403);
                        $record->update(['is_published' => true, 'published_at' => $record->published_at ?? now()]);
                    }),
                Action::make('unpublish')
                    ->label('Retrage')
                    ->icon('heroicon-o-eye-slash')
                    ->color('gray')
                    ->visible(fn (Page $record): bool => $record->is_published && self::userCan('update'))
                    ->requiresConfirmation()
                    ->action(function (Page $record): void {
                        abort_unless(self::userCan('update'), 403);
                        $record->update(['is_published' => false]);
                    }),
                EditAction::make(),
            ])
            ->toolbarActions([
                CmsTable::bulkActions(self::class, 'is_published'),
            ]);
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['title', 'slug'];
    }

    public static function getPages(): array
    {
        return [
            'index' => PageResource\Pages\ListPages::route('/'),
            'create' => PageResource\Pages\CreatePage::route('/create'),
            'edit' => PageResource\Pages\EditPage::route('/{record}/edit'),
        ];
    }
}
