<?php

namespace App\Filament\Resources\Growth\EmailTemplates;

use App\Enums\EmailTemplateType;
use App\Filament\Resources\Growth\Concerns\GrowthAuthorization;
use App\Models\EmailTemplate;
use App\Services\EmailMarketing\CampaignContentBuilder;
use App\Services\EmailMarketing\HtmlSanitizer;
use App\Services\EmailMarketing\PlaceholderRenderer;
use App\Services\EmailMarketing\TestMessageSender;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Throwable;

/**
 * Creștere → Șabloane e-mail (marketing). The content is plain HTML with `{{variabilă}}` placeholders replaced by
 * a strict renderer – it is never evaluated as Blade/PHP. The shared layout adds the sender identity and the
 * unsubscribe link to every message.
 */
class EmailTemplateResource extends Resource
{
    use \App\Support\Filament\SentenceCaseLabels;

    use GrowthAuthorization;

    protected static ?string $model = EmailTemplate::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-document-text';

    protected static string|\UnitEnum|null $navigationGroup = 'Creștere';

    protected static ?int $navigationSort = 33;

    protected static ?string $modelLabel = 'șablon de e-mail';

    protected static ?string $pluralModelLabel = 'șabloane de e-mail';

    protected static ?string $navigationLabel = 'Șabloane e-mail';

    protected static ?string $recordTitleAttribute = 'name';

    public static function permissionModule(): string
    {
        return 'email_marketing';
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('type', EmailTemplateType::Marketing->value);
    }

    /**
     * Subject / HTML / text fields shared with the campaign editor.
     *
     * @return array<int, \Filament\Schemas\Components\Component>
     */
    public static function contentFields(): array
    {
        $knownVariables = fn (string $label): \Closure => fn (): \Closure => function (string $attribute, mixed $value, \Closure $fail) use ($label): void {
            $unknown = app(PlaceholderRenderer::class)->unknownVariables(is_string($value) ? $value : '');

            if ($unknown !== []) {
                $fail($label.': variabile necunoscute – '.implode(', ', array_map(fn (string $v) => '{{'.$v.'}}', $unknown)).'.');
            }
        };

        return [
            TextInput::make('subject')->label('Subiect')->required()->maxLength(255)->rule($knownVariables('Subiect')),
            Textarea::make('html')->label('Conținut (HTML)')->required()->rows(16)->maxLength(200000)->columnSpanFull()
                ->extraInputAttributes(['style' => 'font-family: ui-monospace, monospace; font-size: .8125rem;', 'spellcheck' => 'false'])
                ->rule($knownVariables('Conținut'))
                ->dehydrateStateUsing(fn (?string $state): string => HtmlSanitizer::clean($state))
                ->helperText('Doar corpul mesajului. Antetul, datele expeditorului și linkul de dezabonare sunt adăugate automat de machetă. Scripturile și formularele sunt eliminate la salvare.'),
            Textarea::make('text')->label('Variantă text simplu (opțional)')->rows(6)->maxLength(100000)->columnSpanFull()
                ->rule($knownVariables('Text'))
                ->helperText('Dacă rămâne gol, varianta text este generată automat din HTML.'),
            View::make('filament.growth.variables-help')->viewData(['variables' => PlaceholderRenderer::VARIABLES])->columnSpanFull(),
        ];
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Șablon')->columns(2)->schema([
                TextInput::make('name')->label('Denumire internă')->required()->maxLength(255)->columnSpanFull(),
                ...self::contentFields(),
            ])->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->label('Denumire')->searchable()->sortable(),
                TextColumn::make('subject')->label('Subiect')->searchable()->wrap(),
                TextColumn::make('updated_at')->label('Modificat la')->dateTime('d.m.Y H:i')->sortable(),
            ])
            ->recordActions([
                self::previewAction(fn (EmailTemplate $record): array => [$record->subject, null, $record->html, $record->text]),
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    /**
     * Preview (desktop + mobile width) rendered with sample values. $source returns [subject, preheader, html, text].
     */
    public static function previewAction(\Closure $source): Action
    {
        return Action::make('preview')->label('Previzualizare')->icon('heroicon-o-eye')->color('gray')
            ->authorize(fn (): bool => self::userCan('view'))
            ->modalHeading('Previzualizare (date de exemplu)')
            ->modalWidth('5xl')
            ->modalSubmitAction(false)->modalCancelActionLabel('Închide')
            ->modalContent(function (Action $action) use ($source) {
                [$subject, $preheader, $html, $text] = $action->evaluate($source);

                try {
                    $message = app(CampaignContentBuilder::class)->preview($subject, $preheader, HtmlSanitizer::clean($html), $text);
                } catch (Throwable $e) {
                    report($e);
                    $message = ['subject' => (string) $subject, 'html' => '', 'text' => ''];
                }

                return view('filament.growth.email-preview', ['subject' => $message['subject'], 'html' => $message['html'], 'text' => $message['text']]);
            });
    }

    /**
     * "Send a test to myself" through the marketing mailer. $source returns [subject, preheader, html, text, fromEmail, fromName].
     */
    public static function sendTestAction(\Closure $source): Action
    {
        return Action::make('sendTest')->label('Trimite-mi un test')->icon('heroicon-o-paper-airplane')->color('gray')
            ->authorize(fn (): bool => self::userCan('update'))
            ->requiresConfirmation()
            ->modalDescription(fn (): string => 'Mesajul de test este trimis doar la adresa dumneavoastră ('.auth()->user()?->email.'), cu date de exemplu și fără urmărire.')
            ->action(function (Action $action) use ($source): void {
                [$subject, $preheader, $html, $text, $fromEmail, $fromName] = array_pad((array) $action->evaluate($source), 6, null);

                try {
                    app(TestMessageSender::class)->send((string) auth()->user()?->email, $subject, $preheader, HtmlSanitizer::clean($html), $text, $fromEmail, $fromName);
                } catch (Throwable $e) {
                    report($e);
                    Notification::make()->title('Testul nu a putut fi trimis')->body(mb_substr($e->getMessage(), 0, 300))->danger()->send();

                    return;
                }

                Notification::make()->title('Mesajul de test a fost trimis la '.auth()->user()?->email.'.')->success()->send();
            });
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListEmailTemplates::route('/'),
            'create' => Pages\CreateEmailTemplate::route('/create'),
            'edit' => Pages\EditEmailTemplate::route('/{record}/edit'),
        ];
    }
}
