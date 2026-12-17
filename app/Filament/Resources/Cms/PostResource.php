<?php

namespace App\Filament\Resources\Cms;

use App\Enums\PostStatus;
use App\Filament\Resources\Cms\Components\MediaPicker;
use App\Filament\Resources\Cms\Support\CmsFields;
use App\Filament\Resources\Cms\Support\CmsTable;
use App\Models\Post;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

/**
 * Blog posts with the editorial workflow draft → review → published. The status only changes through the workflow
 * actions; approving records the signed-in user as reviewer (`reviewed_by`), which is mandatory for AI drafts.
 */
class PostResource extends CmsResource
{
    protected static ?string $model = Post::class;

    protected static string $permissionModule = 'blog';

    protected static ?string $slug = 'cms/blog';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-newspaper';

    protected static ?int $navigationSort = 110;

    protected static ?string $recordTitleAttribute = 'title';

    protected static ?string $modelLabel = 'articol';

    protected static ?string $pluralModelLabel = 'articole';

    protected static ?string $navigationLabel = 'Blog';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Tabs::make('post')->tabs([
                Tab::make('Articol')->icon('heroicon-o-newspaper')->columns(2)->schema([
                    CmsFields::title(),
                    CmsFields::slug(),
                    Select::make('category_id')->label('Categorie')->relationship('category', 'name')->searchable()->preload()->placeholder('Fără categorie'),
                    Select::make('author_id')->label('Autor')->relationship('author', 'name')->searchable()->preload()
                        ->default(fn (): ?int => Filament::auth()->id()),
                    Textarea::make('excerpt')->label('Rezumat')->rows(3)->maxLength(1000)->columnSpanFull(),
                    MediaPicker::make('cover_media_id')->label('Imagine de copertă')->folder('blog')->columnSpanFull(),
                    CmsFields::richText(),
                ]),
                Tab::make('Publicare')->icon('heroicon-o-eye')->schema([
                    Text::make(fn (?Post $record): string => 'Stare: '.($record?->status ?? PostStatus::Draft)->label()
                        .($record?->reviewer ? ' · revizuit de '.$record->reviewer->name : '')),
                    Text::make('Articol generat cu AI: poate fi publicat doar după ce un om îl verifică și îl aprobă (acțiunea „Aprobă și publică”).')
                        ->color('warning')
                        ->visible(fn (?Post $record): bool => (bool) $record?->ai_generated),
                    Text::make('Starea se schimbă din butoanele paginii: „Trimite la revizuire”, „Aprobă și publică”, „Retrage în ciornă”. Un articol nou este salvat ca ciornă.')
                        ->color('gray'),
                    DateTimePicker::make('published_at')
                        ->label('Data publicării')
                        ->seconds(false)
                        ->helperText('Opțional. O dată în viitor programează apariția articolului după aprobare; goală = momentul aprobării.'),
                ]),
                CmsFields::seoTab(),
            ])->persistTabInQueryString(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                CmsTable::thumbnail('coverMedia', 'Copertă'),
                TextColumn::make('title')->label('Titlu')->searchable()->sortable()->wrap()
                    ->description(fn (Post $record): string => '/blog/'.$record->slug),
                TextColumn::make('status')->label('Stare')->badge()->sortable(),
                IconColumn::make('ai_generated')->label('AI')->boolean()
                    ->trueIcon('heroicon-o-sparkles')->falseIcon('heroicon-o-minus')->trueColor('warning')->falseColor('gray'),
                TextColumn::make('category.name')->label('Categorie')->toggleable(),
                TextColumn::make('author.name')->label('Autor')->toggleable(),
                TextColumn::make('reviewer.name')->label('Revizuit de')->placeholder('—')->toggleable(),
                TextColumn::make('published_at')->label('Publicat la')->dateTime(CmsTable::DATE_FORMAT)->sortable(),
                CmsTable::updatedAt(),
            ])
            ->defaultSort('id', 'desc')
            ->filters([
                SelectFilter::make('status')->label('Stare')->options(PostStatus::class),
                SelectFilter::make('category_id')->label('Categorie')->relationship('category', 'name'),
                TernaryFilter::make('ai_generated')->label('Generat cu AI'),
            ])
            ->recordActions([
                self::submitForReviewAction(),
                self::approveAction(),
                self::unpublishAction(),
                EditAction::make(),
            ])
            ->toolbarActions([BulkActionGroup::make([DeleteBulkAction::make()])]);
    }

    public static function submitForReviewAction(): Action
    {
        return Action::make('submitForReview')
            ->label('Trimite la revizuire')
            ->icon('heroicon-o-paper-airplane')
            ->color('warning')
            ->visible(fn (Post $record): bool => $record->status === PostStatus::Draft && self::userCan('update'))
            ->action(function (Post $record): void {
                abort_unless(self::userCan('update'), 403);
                $record->update(['status' => PostStatus::Review]);
                Notification::make()->title('Articolul a fost trimis la revizuire.')->success()->send();
            });
    }

    public static function approveAction(): Action
    {
        return Action::make('approveAndPublish')
            ->label('Aprobă și publică')
            ->icon('heroicon-o-check-badge')
            ->color('success')
            ->visible(fn (Post $record): bool => $record->status !== PostStatus::Published && self::userCan('update'))
            ->requiresConfirmation()
            ->modalHeading('Aprobă și publică articolul')
            ->modalDescription(fn (Post $record): string => $record->ai_generated
                ? 'Articolul a fost generat cu AI. Confirmați că l-ați citit integral, că informațiile sunt corecte și că nu conține afirmații neverificate despre companie. Veți fi înregistrat(ă) ca revizor.'
                : 'Confirmați că articolul a fost verificat. Veți fi înregistrat(ă) ca revizor.')
            ->action(function (Post $record): void {
                abort_unless(self::userCan('update'), 403);

                $record->update([
                    'reviewed_by' => Filament::auth()->id(),
                    'status' => PostStatus::Published,
                    'published_at' => $record->published_at ?? now(),
                ]);

                audit('post.approved', $record, ['ai_generated' => (bool) $record->ai_generated]);
                Notification::make()->title('Articolul a fost aprobat și publicat.')->success()->send();
            });
    }

    public static function unpublishAction(): Action
    {
        return Action::make('backToDraft')
            ->label('Retrage în ciornă')
            ->icon('heroicon-o-arrow-uturn-left')
            ->color('gray')
            ->visible(fn (Post $record): bool => $record->status !== PostStatus::Draft && self::userCan('update'))
            ->requiresConfirmation()
            ->action(function (Post $record): void {
                abort_unless(self::userCan('update'), 403);
                $record->update(['status' => PostStatus::Draft]);
                Notification::make()->title('Articolul a fost retras în ciornă.')->success()->send();
            });
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['title', 'slug'];
    }

    public static function getPages(): array
    {
        return [
            'index' => PostResource\Pages\ListPosts::route('/'),
            'create' => PostResource\Pages\CreatePost::route('/create'),
            'edit' => PostResource\Pages\EditPost::route('/{record}/edit'),
        ];
    }
}
