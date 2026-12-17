<?php

namespace App\Filament\Resources\Cms;

use App\Filament\Resources\Cms\Support\CmsTable;
use App\Models\Testimonial;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

/**
 * Customer testimonials. The table starts empty: only real reviews may be entered, and a review can be marked
 * "verified" only when its public source (name + URL) is recorded.
 */
class TestimonialResource extends CmsResource
{
    public const SOURCES = ['Google', 'Facebook', 'E-mail', 'Formular site', 'Telefon'];

    protected static ?string $model = Testimonial::class;

    protected static string $permissionModule = 'testimonials';

    protected static ?string $slug = 'cms/testimonials';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-chat-bubble-left-right';

    protected static ?int $navigationSort = 120;

    protected static ?string $recordTitleAttribute = 'author_name';

    protected static ?string $modelLabel = 'recenzie';

    protected static ?string $pluralModelLabel = 'recenzii';

    protected static ?string $navigationLabel = 'Recenzii';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('author_name')
                ->label('Autor')
                ->required()
                ->maxLength(255)
                ->helperText('Numele așa cum apare în sursa publică (sau prenume + inițială, cu acordul clientului).'),
            Select::make('rating')
                ->label('Notă')
                ->options([5 => '5 stele', 4 => '4 stele', 3 => '3 stele', 2 => '2 stele', 1 => '1 stea'])
                ->placeholder('Fără notă'),
            Textarea::make('content')
                ->label('Textul recenziei')
                ->required()
                ->rows(5)
                ->maxLength(5000)
                ->columnSpanFull()
                ->helperText('Introduceți doar recenzii reale, exact așa cum au fost scrise de client. Nu inventați și nu rescrieți recenzii.'),
            TextInput::make('source')
                ->label('Sursă')
                ->maxLength(64)
                ->datalist(self::SOURCES)
                ->requiredIfAccepted('is_verified')
                ->validationMessages(['required_if_accepted' => 'Sursa este obligatorie pentru o recenzie verificată.']),
            TextInput::make('source_url')
                ->label('Link către sursă')
                ->maxLength(500)
                ->url()
                ->requiredIfAccepted('is_verified')
                ->validationMessages(['required_if_accepted' => 'Linkul către sursă este obligatoriu pentru o recenzie verificată.'])
                ->helperText('Adresa publică unde poate fi văzută recenzia (ex.: profilul Google al companiei).'),
            Toggle::make('is_verified')
                ->label('Verificată')
                ->helperText('Poate fi bifată doar dacă sursa și linkul către sursă sunt completate. Pe prima pagină apar doar recenziile verificate.')
                ->rule(fn (Get $get): \Closure => function (string $attribute, mixed $value, \Closure $fail) use ($get): void {
                    if ($value && (blank($get('source')) || blank($get('source_url')))) {
                        $fail(__('cms.testimonials.source_required'));
                    }
                }),
            Toggle::make('is_published')->label('Publicată'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('author_name')->label('Autor')->searchable()->sortable(),
                TextColumn::make('content')->label('Recenzie')->limit(90)->wrap()->searchable(),
                TextColumn::make('rating')->label('Notă')->formatStateUsing(fn (?int $state): string => $state ? $state.' / 5' : '—')->sortable(),
                TextColumn::make('source')->label('Sursă')->badge()
                    ->url(fn (Testimonial $record): ?string => $record->source_url, shouldOpenInNewTab: true),
                IconColumn::make('is_verified')->label('Verificată')->boolean(),
                IconColumn::make('is_published')->label('Publicată')->boolean(),
                CmsTable::updatedAt(),
            ])
            ->defaultSort('id', 'desc')
            ->emptyStateHeading('Nicio recenzie')
            ->emptyStateDescription('Adăugați doar recenzii reale, cu sursa lor. Site-ul nu afișează secțiunea de recenzii cât timp nu există recenzii verificate și publicate.')
            ->filters([
                TernaryFilter::make('is_verified')->label('Verificată'),
                TernaryFilter::make('is_published')->label('Publicată'),
            ])
            ->recordActions([EditAction::make()])
            ->toolbarActions([CmsTable::bulkActions(self::class, 'is_published')]);
    }

    public static function getGloballySearchableAttributes(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => TestimonialResource\Pages\ListTestimonials::route('/'),
            'create' => TestimonialResource\Pages\CreateTestimonial::route('/create'),
            'edit' => TestimonialResource\Pages\EditTestimonial::route('/{record}/edit'),
        ];
    }
}
