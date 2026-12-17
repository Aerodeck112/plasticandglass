<?php

namespace App\Filament\Resources\Crm\Customers\RelationManagers;

use App\Filament\Resources\Crm\Vehicles\VehicleResource;
use App\Models\Vehicle;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;

/**
 * A customer can own several vehicles. Uses the vehicles module permissions.
 */
class VehiclesRelationManager extends RelationManager
{
    protected static string $relationship = 'vehicles';

    protected static ?string $title = 'Autovehicule';

    protected static ?string $modelLabel = 'autovehicul';

    public function isReadOnly(): bool
    {
        return false;
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return (bool) Filament::auth()->user()?->can('vehicles.view');
    }

    public function getAuthorizationResponse(string $action, ?Model $record = null): Response
    {
        $permission = VehicleResource::permissionFor($action);

        return $permission && Filament::auth()->user()?->can($permission) ? Response::allow() : Response::deny();
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components(VehicleResource::vehicleFields())->columns(3);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('plate')
            ->recordUrl(fn (Vehicle $record): string => VehicleResource::getUrl('view', ['record' => $record]))
            ->columns([
                TextColumn::make('plate')->label('Nr. înmatriculare')->weight('bold')->placeholder('–'),
                TextColumn::make('vin')->label('VIN')->placeholder('–'),
                TextColumn::make('make')->label('Marcă')->placeholder('–'),
                TextColumn::make('model')->label('Model')->placeholder('–'),
                TextColumn::make('year')->label('An')->placeholder('–'),
            ])
            ->headerActions([CreateAction::make()->label('Adaugă autovehicul')])
            ->recordActions([EditAction::make()]);
    }
}
