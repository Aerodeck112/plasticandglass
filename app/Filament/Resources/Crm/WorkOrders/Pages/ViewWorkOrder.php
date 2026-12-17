<?php

namespace App\Filament\Resources\Crm\WorkOrders\Pages;

use App\Enums\WorkOrderStatus;
use App\Filament\Resources\Crm\WorkOrders\WorkOrderResource;
use App\Models\WorkOrder;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;

class ViewWorkOrder extends ViewRecord
{
    protected static string $resource = WorkOrderResource::class;

    public function getTitle(): string
    {
        return 'Lucrarea '.$this->getRecord()->number;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('changeStatus')->label('Schimbă starea')->icon('heroicon-o-arrow-path')
                ->authorize(fn (): bool => (bool) auth()->user()?->can('work_orders.update'))
                ->schema([
                    Select::make('status')->label('Stare nouă')->options(WorkOrderStatus::options())->required()
                        ->default(fn (WorkOrder $record): ?string => $record->status?->value),
                    TextInput::make('note')->label('Observație (opțional)')->maxLength(500),
                ])
                ->action(function (WorkOrder $record, array $data): void {
                    $change = $record->transitionTo(WorkOrderStatus::from($data['status']), auth()->user(), $data['note'] ?? null);
                    Notification::make()->title($change ? 'Starea a fost actualizată.' : 'Lucrarea are deja această stare.')
                        ->status($change ? 'success' : 'info')->send();
                }),
            Action::make('pdf')->label('Fișă de intervenție (PDF)')->icon('heroicon-o-printer')->color('gray')
                ->authorize(fn (): bool => (bool) auth()->user()?->can('work_orders.view'))
                ->url(fn (WorkOrder $record): string => route('crm.work-orders.pdf', $record), shouldOpenInNewTab: true),
            EditAction::make(),
        ];
    }
}
