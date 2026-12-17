<?php

namespace App\Filament\Resources\Crm\Leads\Pages;

use App\Enums\AppointmentStatus;
use App\Enums\CustomerType;
use App\Enums\InsuranceType;
use App\Filament\Resources\Crm\Appointments\AppointmentResource;
use App\Filament\Resources\Crm\Claims\ClaimResource;
use App\Filament\Resources\Crm\Concerns\CrmForm;
use App\Filament\Resources\Crm\Leads\LeadResource;
use App\Filament\Resources\Crm\Quotes\QuoteResource;
use App\Filament\Resources\Crm\WorkOrders\WorkOrderResource;
use App\Models\Appointment;
use App\Models\Claim;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\PipelineStage;
use App\Models\Quote;
use App\Models\WorkOrder;
use App\Services\Crm\AppointmentService;
use App\Services\Crm\LeadConversionService;
use App\Services\Crm\LeadStageService;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Utilities\Get;

class ViewLead extends ViewRecord
{
    protected static string $resource = LeadResource::class;

    public function getTitle(): string
    {
        return $this->getRecord()->reference.' – '.$this->getRecord()->title;
    }

    protected function getHeaderActions(): array
    {
        $can = fn (string $permission): bool => (bool) auth()->user()?->can($permission);

        return [
            Action::make('moveStage')->label('Mută în etapa')->icon('heroicon-o-arrows-right-left')
                ->authorize(fn (): bool => $can('leads.update'))
                ->schema([
                    Select::make('stage')->label('Etapă')->required()->live()
                        ->options(fn (): array => PipelineStage::query()->ordered()->pluck('name', 'id')->all())
                        ->default(fn (Lead $record) => $record->pipeline_stage_id),
                    Textarea::make('lost_reason')->label('Motivul pierderii')->rows(3)->maxLength(500)
                        ->visible(fn (Get $get): bool => (bool) PipelineStage::query()->find($get('stage'))?->is_lost)
                        ->required(fn (Get $get): bool => (bool) PipelineStage::query()->find($get('stage'))?->is_lost),
                ])
                ->action(function (Lead $record, array $data): void {
                    app(LeadStageService::class)->move($record, (int) $data['stage'], auth()->user(), $data['lost_reason'] ?? null);
                    Notification::make()->title('Etapa a fost actualizată.')->success()->send();
                }),

            Action::make('markContacted')->label('Marchează contactat')->icon('heroicon-o-phone-arrow-up-right')->color('gray')
                ->authorize(fn (): bool => $can('leads.update'))
                ->visible(fn (Lead $record): bool => $record->contacted_at === null)
                ->action(function (Lead $record): void {
                    $record->forceFill(['contacted_at' => now()])->save();
                    Notification::make()->title('Solicitarea a fost marcată ca fiind contactată.')->success()->send();
                }),

            Action::make('assign')->label('Atribuie')->icon('heroicon-o-user-plus')->color('gray')
                ->authorize(fn (): bool => $can('leads.assign'))
                ->schema([CrmForm::userSelect()->default(fn (Lead $record) => $record->assigned_to)])
                ->action(function (Lead $record, array $data): void {
                    $record->update(['assigned_to' => $data['assigned_to'] ?? null]);
                    Notification::make()->title('Responsabilul a fost actualizat.')->success()->send();
                }),

            Action::make('convert')->label('Convertește în client')->icon('heroicon-o-user-circle')->color('success')
                ->authorize(fn (): bool => $can('leads.update') && $can('customers.create'))
                ->visible(fn (Lead $record): bool => $record->customer_id === null)
                ->modalDescription(function (Lead $record): string {
                    $match = Customer::findByContact($record->contact_email, $record->contact_phone);

                    return $match
                        ? 'Există deja un client cu același e-mail sau telefon: '.$match->display_name.'. Solicitarea va fi legată de acest client (fără dublură).'
                        : 'Nu există un client cu aceste date de contact. Se va crea o fișă nouă de client.';
                })
                ->schema([
                    Select::make('type')->label('Tip client')->options(CustomerType::options())->default(CustomerType::Person->value)->required()->live(),
                    TextInput::make('company_name')->label('Denumire firmă')->maxLength(255)
                        ->visible(fn (Get $get): bool => $get('type') === CustomerType::Company->value)
                        ->required(fn (Get $get): bool => $get('type') === CustomerType::Company->value),
                    TextInput::make('cui')->label('CUI')->maxLength(32)->visible(fn (Get $get): bool => $get('type') === CustomerType::Company->value),
                ])
                ->action(function (Lead $record, array $data): void {
                    $result = app(LeadConversionService::class)->convert($record, $data);

                    Notification::make()
                        ->title($result['created'] ? 'Clientul a fost creat și legat de solicitare.' : 'Solicitarea a fost legată de clientul existent.')
                        ->body($result['customer']->display_name)->success()->send();
                }),

            ActionGroup::make([
                Action::make('createQuote')->label('Creează ofertă')->icon('heroicon-o-document-text')
                    ->authorize(fn (): bool => $can('quotes.create'))
                    ->action(function (Lead $record) {
                        $quote = Quote::query()->create([
                            'lead_id' => $record->getKey(),
                            'customer_id' => $record->customer_id,
                            'vehicle_id' => $record->vehicle_id,
                            'title' => $record->title,
                        ]);

                        return redirect(QuoteResource::getUrl('edit', ['record' => $quote]));
                    }),

                Action::make('createAppointment')->label('Creează programare')->icon('heroicon-o-calendar-days')
                    ->authorize(fn (): bool => $can('appointments.create'))
                    ->schema([
                        TextInput::make('title')->label('Titlu')->required()->maxLength(255)->default(fn (Lead $record): string => $record->title),
                        DateTimePicker::make('starts_at')->label('Început')->seconds(false)->required(),
                        DateTimePicker::make('ends_at')->label('Sfârșit')->seconds(false)->after('starts_at'),
                        CrmForm::userSelect()->default(fn (Lead $record) => $record->assigned_to ?: auth()->id()),
                    ])
                    ->action(function (Lead $record, array $data): void {
                        $conflicts = app(AppointmentService::class)->conflicts($data['starts_at'], $data['ends_at'] ?? null, $data['assigned_to'] ?? null, null);

                        $appointment = Appointment::query()->create($data + [
                            'lead_id' => $record->getKey(),
                            'customer_id' => $record->customer_id,
                            'vehicle_id' => $record->vehicle_id,
                            'service_id' => $record->service_id,
                            'status' => AppointmentStatus::Requested,
                            'created_by' => auth()->id(),
                        ]);

                        Notification::make()->title('Programarea a fost creată.')
                            ->body($conflicts->isNotEmpty() ? 'Atenție: responsabilul mai are '.$conflicts->count().' programare(ări) suprapuse. Verificați calendarul.' : null)
                            ->status($conflicts->isNotEmpty() ? 'warning' : 'success')
                            ->actions([Action::make('open')->label('Deschide')->url(AppointmentResource::getUrl('edit', ['record' => $appointment]))])
                            ->send();
                    }),

                Action::make('createClaim')->label('Creează dosar de daună')->icon('heroicon-o-shield-exclamation')
                    ->authorize(fn (): bool => $can('claims.create'))
                    ->action(function (Lead $record) {
                        $claim = Claim::query()->create([
                            'lead_id' => $record->getKey(),
                            'customer_id' => $record->customer_id,
                            'vehicle_id' => $record->vehicle_id,
                            'insurance_type' => InsuranceType::Other,
                            'assigned_to' => $record->assigned_to,
                        ]);

                        return redirect(ClaimResource::getUrl('edit', ['record' => $claim]));
                    }),

                Action::make('createWorkOrder')->label('Creează lucrare')->icon('heroicon-o-wrench-screwdriver')
                    ->authorize(fn (): bool => $can('work_orders.create'))
                    ->action(function (Lead $record) {
                        $workOrder = WorkOrder::query()->create([
                            'lead_id' => $record->getKey(),
                            'customer_id' => $record->customer_id,
                            'vehicle_id' => $record->vehicle_id,
                            'title' => $record->title,
                            'assigned_to' => $record->assigned_to,
                        ]);

                        return redirect(WorkOrderResource::getUrl('edit', ['record' => $workOrder]));
                    }),
            ])->label('Creează')->icon('heroicon-o-plus-circle')->button()->color('primary'),

            EditAction::make(),
        ];
    }
}
