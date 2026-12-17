<?php

namespace App\Filament\Resources\Cms;

use App\Enums\FormSubmissionStatus;
use App\Filament\Resources\Cms\Support\CmsTable;
use App\Models\Attachment;
use App\Models\FormSubmission;
use App\Models\Lead;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\ViewAction;
use Filament\Facades\Filament;
use Filament\Infolists\Components\KeyValueEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Throwable;
use UnitEnum;

/**
 * Read-only list / detail of the public form submissions. Attachments are private files and are only reachable
 * through the authorised download route (`cms.attachments.download`).
 */
class FormSubmissionResource extends CmsResource
{
    protected static ?string $model = FormSubmission::class;

    protected static string $permissionModule = 'forms';

    protected static ?string $slug = 'cms/form-submissions';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-inbox-arrow-down';

    protected static ?int $navigationSort = 131;

    protected static ?string $recordTitleAttribute = 'reference';

    protected static ?string $modelLabel = 'trimitere de formular';

    protected static ?string $pluralModelLabel = 'trimiteri de formulare';

    protected static ?string $navigationLabel = 'Formulare – trimiteri';

    protected static bool $isGloballySearchable = false;

    public static function getAuthorizationResponse(string|UnitEnum $action, ?Model $record = null): Response
    {
        // Submissions are created by the public forms only and are never edited.
        if (in_array($action instanceof UnitEnum ? $action->name : $action, ['create', 'update', 'replicate', 'reorder'], true)) {
            return Response::deny();
        }

        return parent::getAuthorizationResponse($action, $record);
    }

    public static function getNavigationBadge(): ?string
    {
        try {
            $count = FormSubmission::query()->where('status', FormSubmissionStatus::New->value)->count();
        } catch (Throwable) {
            return null;
        }

        return $count > 0 ? (string) $count : null;
    }

    /**
     * Admin URL of the lead created from the submission, when the CRM lead resource exists and the user may open it.
     */
    public static function leadUrl(?Lead $lead): ?string
    {
        if (! $lead || ! Filament::auth()->user()?->can('leads.view')) {
            return null;
        }

        try {
            $resource = Filament::getModelResource(Lead::class);

            if (! $resource) {
                return null;
            }

            foreach (['view', 'edit'] as $page) {
                if ($resource::hasPage($page)) {
                    return $resource::getUrl($page, ['record' => $lead]);
                }
            }
        } catch (Throwable) {
            // CRM resource not available
        }

        return null;
    }

    /**
     * Attachments of the submission and (for users allowed to see leads) of the lead created from it.
     *
     * @return Collection<int, Attachment>
     */
    public static function attachmentsFor(FormSubmission $submission): Collection
    {
        $attachments = $submission->attachments()->get();

        if ($submission->lead_id && Filament::auth()->user()?->can('leads.view')) {
            $attachments = $attachments->merge(
                Attachment::query()
                    ->where('attachable_type', (new Lead)->getMorphClass())
                    ->where('attachable_id', $submission->lead_id)
                    ->get(),
            );
        }

        return $attachments->unique('id')->values();
    }

    /**
     * Payload as label => printable value, using the labels of the form definition when available.
     *
     * @return array<string, string>
     */
    public static function payloadFor(FormSubmission $submission): array
    {
        $labels = [];

        foreach ($submission->formDefinition?->fields() ?? [] as $field) {
            if (is_array($field) && isset($field['name'])) {
                $labels[(string) $field['name']] = (string) ($field['label'] ?? $field['name']);
            }
        }

        $rows = [];

        foreach ((array) $submission->payload as $key => $value) {
            $value = match (true) {
                is_bool($value) => $value ? 'Da' : 'Nu',
                is_array($value) => implode(', ', array_map(fn ($item): string => is_scalar($item) ? (string) $item : (string) json_encode($item, JSON_UNESCAPED_UNICODE), $value)),
                default => (string) $value,
            };

            $label = $labels[$key] ?? (string) $key;
            $rows[isset($rows[$label]) ? $label.' ('.$key.')' : $label] = $value === '' ? '—' : $value;
        }

        return $rows;
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make('Trimitere')->columns(3)->schema([
                TextEntry::make('reference')->label('Referință')->copyable(),
                TextEntry::make('created_at')->label('Primită la')->dateTime(CmsTable::DATE_FORMAT),
                TextEntry::make('status')->label('Stare')->badge(),
                TextEntry::make('form_key')->label('Formular')
                    ->formatStateUsing(fn (string $state, FormSubmission $record): string => $record->formDefinition?->name ?? $state),
                TextEntry::make('spam_score')->label('Scor spam')->badge()
                    ->color(fn (int $state): string => $state >= 50 ? 'danger' : ($state >= 20 ? 'warning' : 'success')),
                TextEntry::make('lead.reference')->label('Solicitare (lead)')->placeholder('—')
                    ->url(fn (FormSubmission $record): ?string => self::leadUrl($record->lead))
                    ->color(fn (FormSubmission $record): ?string => self::leadUrl($record->lead) ? 'primary' : null),
            ]),
            Section::make('Date completate')->schema([
                KeyValueEntry::make('payload_rows')
                    ->hiddenLabel()
                    ->keyLabel('Câmp')
                    ->valueLabel('Răspuns')
                    ->getStateUsing(fn (FormSubmission $record): array => self::payloadFor($record)),
            ]),
            Section::make('Fișiere atașate')->schema([
                View::make('filament.cms.submission-attachments')
                    ->viewData(fn (FormSubmission $record): array => ['attachments' => self::attachmentsFor($record)]),
            ]),
            Section::make('Consimțământ și proveniență')->columns(3)->collapsed()->schema([
                TextEntry::make('consent_processing_at')->label('Acord prelucrare date')->dateTime(CmsTable::DATE_FORMAT)->placeholder('—'),
                TextEntry::make('consent_marketing')->label('Acord marketing')->formatStateUsing(fn (bool $state): string => $state ? 'Da' : 'Nu'),
                TextEntry::make('landing_page')->label('Pagina de intrare')->placeholder('—'),
                TextEntry::make('referrer')->label('Sursă (referrer)')->placeholder('—'),
                TextEntry::make('utm_summary')->label('UTM')->placeholder('—')
                    ->getStateUsing(fn (FormSubmission $record): ?string => collect((array) $record->utm)
                        ->filter(fn ($value): bool => is_scalar($value) && $value !== '')
                        ->map(fn ($value, $key): string => $key.'='.$value)->implode(', ') ?: null),
                TextEntry::make('user_agent')->label('Browser')->placeholder('—')->columnSpanFull(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['formDefinition', 'lead'])->withCount('attachments'))
            ->columns([
                TextColumn::make('reference')->label('Referință')->searchable()->sortable(),
                TextColumn::make('form_key')->label('Formular')->badge()
                    ->formatStateUsing(fn (string $state, FormSubmission $record): string => $record->formDefinition?->name ?? $state),
                TextColumn::make('status')->label('Stare')->badge()->sortable(),
                TextColumn::make('lead.reference')->label('Solicitare (lead)')->placeholder('—')
                    ->url(fn (FormSubmission $record): ?string => self::leadUrl($record->lead)),
                TextColumn::make('attachments_count')->label('Fișiere')->numeric(),
                IconColumn::make('consent_marketing')->label('Marketing')->boolean()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('spam_score')->label('Spam')->numeric()->sortable()->toggleable(),
                TextColumn::make('created_at')->label('Primită la')->dateTime(CmsTable::DATE_FORMAT)->sortable(),
            ])
            ->defaultSort('id', 'desc')
            ->filters([
                SelectFilter::make('status')->label('Stare')->options(FormSubmissionStatus::class),
                SelectFilter::make('form_key')->label('Formular')
                    ->options(fn (): array => FormSubmission::query()->distinct()->orderBy('form_key')->pluck('form_key', 'form_key')->all()),
            ])
            ->recordActions([ViewAction::make()])
            ->toolbarActions([BulkActionGroup::make([DeleteBulkAction::make()])]);
    }

    /**
     * "Mark as …" actions for the detail page (need forms.update).
     *
     * @return array<int, Action>
     */
    public static function statusActions(): array
    {
        $definitions = [
            [FormSubmissionStatus::Processed, 'heroicon-o-check', 'success'],
            [FormSubmissionStatus::Spam, 'heroicon-o-no-symbol', 'danger'],
            [FormSubmissionStatus::Archived, 'heroicon-o-archive-box', 'gray'],
            [FormSubmissionStatus::New, 'heroicon-o-arrow-uturn-left', 'gray'],
        ];

        return array_map(fn (array $definition): Action => Action::make('mark_'.$definition[0]->value)
            ->label('Marchează: '.$definition[0]->label())
            ->icon($definition[1])
            ->color($definition[2])
            ->visible(fn (FormSubmission $record): bool => $record->status !== $definition[0] && self::userCan('update'))
            ->action(function (FormSubmission $record) use ($definition): void {
                abort_unless(self::userCan('update'), 403);

                $record->update(['status' => $definition[0]]);
                audit('form_submission.status_changed', $record, ['status' => $definition[0]->value]);
            }), $definitions);
    }

    public static function getPages(): array
    {
        return [
            'index' => FormSubmissionResource\Pages\ListFormSubmissions::route('/'),
            'view' => FormSubmissionResource\Pages\ViewFormSubmission::route('/{record}'),
        ];
    }
}
