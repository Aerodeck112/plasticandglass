<?php

namespace App\Filament\Resources\Cms\MenuResource\RelationManagers;

use App\Filament\Resources\Cms\CmsRelationManager;
use App\Filament\Resources\Cms\Support\CmsFields;
use App\Models\MenuItem;
use App\Models\Page;
use App\Models\Post;
use App\Models\Service;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Items of a menu: reorderable, one level of nesting (parent → children), each linked to a page / service / post
 * or to a custom URL.
 */
class ItemsRelationManager extends CmsRelationManager
{
    /** morph alias => [label, model, title column]. */
    public const LINK_TYPES = [
        'page' => ['Pagină', Page::class, 'title'],
        'service' => ['Serviciu', Service::class, 'title'],
        'post' => ['Articol de blog', Post::class, 'title'],
    ];

    protected static string $permissionModule = 'menus';

    protected static string $relationship = 'allItems';

    protected static ?string $title = 'Elementele meniului';

    protected static ?string $recordTitleAttribute = 'label';

    public function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('label')->label('Text afișat')->required()->maxLength(255),
            Select::make('parent_id')
                ->label('Element părinte')
                ->placeholder('Niciunul (nivel principal)')
                ->options(fn (?MenuItem $record): array => MenuItem::query()
                    ->where('menu_id', $this->getOwnerRecord()->getKey())
                    ->whereNull('parent_id')
                    ->when($record, fn (Builder $query) => $query->whereKeyNot($record->getKey()))
                    ->orderBy('sort_order')->orderBy('id')
                    ->pluck('label', 'id')->all())
                // An item that already has children cannot itself become a child (single nesting level).
                ->disabled(fn (?MenuItem $record): bool => (bool) $record?->children()->exists())
                ->helperText('Alegeți un părinte pentru a crea un submeniu.'),
            Select::make('linkable_type')
                ->label('Legătură către')
                ->placeholder('Adresă personalizată (URL)')
                ->options(array_map(fn (array $type): string => $type[0], self::LINK_TYPES))
                ->native(false)
                ->live()
                ->afterStateUpdated(fn (Set $set) => $set('linkable_id', null)),
            Select::make('linkable_id')
                ->label('Înregistrare')
                ->required()
                ->searchable()
                ->visible(fn (Get $get): bool => isset(self::LINK_TYPES[$get('linkable_type')]))
                ->options(fn (Get $get): array => self::linkOptions($get('linkable_type')))
                ->rule(fn (Get $get): \Closure => function (string $attribute, mixed $value, \Closure $fail) use ($get): void {
                    $type = self::LINK_TYPES[$get('linkable_type')] ?? null;

                    if ($type === null || ! $type[1]::query()->whereKey($value)->exists()) {
                        $fail('Înregistrarea aleasă nu există.');
                    }
                }),
            CmsFields::link('url', 'Adresă (URL)')
                ->required()
                ->visible(fn (Get $get): bool => blank($get('linkable_type')))
                ->helperText('Ex.: /contact, https://exemplu.ro, #sectiune, tel:+40…'),
            Toggle::make('open_in_new_tab')
                ->label('Deschide în filă nouă')
                ->inline(false),
            Toggle::make('is_visible')->label('Vizibil')->default(true)->inline(false),
        ]);
    }

    /**
     * @return array<int|string, string>
     */
    public static function linkOptions(?string $type): array
    {
        $definition = self::LINK_TYPES[$type] ?? null;

        return $definition ? $definition[1]::query()->orderBy($definition[2])->limit(500)->pluck($definition[2], 'id')->all() : [];
    }

    /**
     * Form state → columns (`target`, exclusive url / linkable pair).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function normalize(array $data): array
    {
        $data['target'] = ($data['open_in_new_tab'] ?? false) ? '_blank' : '_self';
        unset($data['open_in_new_tab']);

        if (isset(self::LINK_TYPES[$data['linkable_type'] ?? ''])) {
            $data['url'] = null;
        } else {
            $data['linkable_type'] = null;
            $data['linkable_id'] = null;
        }

        return $data;
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['parent', 'linkable']))
            ->columns([
                TextColumn::make('label')->label('Text')->searchable()
                    ->formatStateUsing(fn (string $state, MenuItem $record): string => ($record->parent_id ? '— ' : '').$state)
                    ->description(fn (MenuItem $record): ?string => $record->parent ? 'în: '.$record->parent->label : null),
                TextColumn::make('destination')->label('Destinație')
                    ->getStateUsing(function (MenuItem $record): string {
                        if ($record->linkable_type) {
                            $type = self::LINK_TYPES[$record->linkable_type][0] ?? $record->linkable_type;

                            return $type.': '.($record->linkable?->title ?? '(înregistrare ștearsă)');
                        }

                        return (string) $record->url;
                    })
                    ->wrap(),
                IconColumn::make('target')->label('Filă nouă')
                    ->getStateUsing(fn (MenuItem $record): bool => $record->target === '_blank')->boolean(),
                IconColumn::make('is_visible')->label('Vizibil')->boolean(),
                TextColumn::make('sort_order')->label('Ordine')->numeric(),
            ])
            ->defaultSort('sort_order')
            ->reorderable('sort_order')
            ->paginated(false)
            ->headerActions([
                CreateAction::make()
                    ->label('Adaugă element')
                    ->mutateDataUsing(function (array $data): array {
                        $data = self::normalize($data);
                        $data['sort_order'] = (int) MenuItem::query()->where('menu_id', $this->getOwnerRecord()->getKey())->max('sort_order') + 1;

                        return $data;
                    }),
            ])
            ->recordActions([
                EditAction::make()
                    ->mutateRecordDataUsing(fn (array $data): array => [...$data, 'open_in_new_tab' => ($data['target'] ?? '_self') === '_blank'])
                    ->mutateDataUsing(fn (array $data): array => self::normalize($data)),
                DeleteAction::make()
                    ->modalDescription('Elementele din submeniul acestui element vor fi șterse și ele.'),
            ])
            ->toolbarActions([BulkActionGroup::make([DeleteBulkAction::make()])]);
    }
}
