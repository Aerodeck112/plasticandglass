<?php

namespace App\Filament\Resources\Cms\Support;

use App\Filament\Resources\Cms\CmsResource;
use App\Filament\Resources\Cms\Components\MediaPicker;
use App\Models\Media;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * Table building blocks shared by the CMS resources.
 */
class CmsTable
{
    public const DATE_FORMAT = 'd.m.Y H:i';

    public static function updatedAt(): TextColumn
    {
        return TextColumn::make('updated_at')
            ->label('Modificat la')
            ->dateTime(self::DATE_FORMAT)
            ->sortable()
            ->toggleable(isToggledHiddenByDefault: true);
    }

    public static function sortOrder(): TextColumn
    {
        return TextColumn::make('sort_order')
            ->label('Ordine')
            ->numeric()
            ->sortable()
            ->toggleable();
    }

    /**
     * Thumbnail of a related Media record (relation name, e.g. "heroMedia").
     */
    public static function thumbnail(string $relation, string $label = 'Imagine'): ImageColumn
    {
        return ImageColumn::make($relation.'_thumbnail')
            ->label($label)
            ->getStateUsing(function (Model $record) use ($relation): ?string {
                $media = $record->{$relation};

                return $media instanceof Media ? MediaPicker::thumbnailUrl($media) : null;
            })
            ->imageSize(48);
    }

    /**
     * "Turn on / turn off" bulk actions for a boolean column plus bulk delete, gated by the resource permissions.
     *
     * @param  class-string<CmsResource>  $resource
     */
    public static function bulkActions(string $resource, ?string $column = null, string $onLabel = 'Publică', string $offLabel = 'Retrage din publicare'): BulkActionGroup
    {
        $actions = [];

        if ($column !== null) {
            foreach ([[true, $onLabel, 'heroicon-o-eye', 'success'], [false, $offLabel, 'heroicon-o-eye-slash', 'gray']] as [$value, $label, $icon, $color]) {
                $actions[] = BulkAction::make(($value ? 'enable_' : 'disable_').$column)
                    ->label($label)
                    ->icon($icon)
                    ->color($color)
                    ->visible(fn (): bool => $resource::userCan('update'))
                    ->requiresConfirmation()
                    ->action(function (Collection $records) use ($column, $value, $resource): void {
                        abort_unless($resource::userCan('update'), 403);

                        // Per-record update so model events (audit, guards) run.
                        $records->each(fn (Model $record) => $record->update([$column => $value]));
                    })
                    ->deselectRecordsAfterCompletion();
            }
        }

        $actions[] = DeleteBulkAction::make();

        return BulkActionGroup::make($actions);
    }
}
