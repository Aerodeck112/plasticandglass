<?php

namespace Tests\Feature\Crm;

use App\Filament\Pages\Crm\AppointmentCalendar;
use App\Filament\Pages\Crm\Dashboard;
use App\Filament\Pages\Crm\LeadKanban;
use App\Filament\Pages\Crm\MyTasks;
use App\Filament\Resources\Crm\Appointments\AppointmentResource;
use App\Filament\Resources\Crm\ClaimDocumentTypes\ClaimDocumentTypeResource;
use App\Filament\Resources\Crm\Claims\ClaimResource;
use App\Filament\Resources\Crm\Customers\CustomerResource;
use App\Filament\Resources\Crm\Insurers\InsurerResource;
use App\Filament\Resources\Crm\Leads\LeadResource;
use App\Filament\Resources\Crm\PipelineStages\PipelineStageResource;
use App\Filament\Resources\Crm\Quotes\QuoteResource;
use App\Filament\Resources\Crm\Vehicles\VehicleResource;
use App\Filament\Resources\Crm\WorkOrders\WorkOrderResource;
use App\Models\Claim;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\Quote;
use App\Models\Vehicle;
use App\Models\WorkOrder;
use PHPUnit\Framework\Attributes\DataProvider;

class PagesSmokeTest extends CrmTestCase
{
    /** @return array<string, array{0: class-string}> */
    public static function resources(): array
    {
        return [
            'leads' => [LeadResource::class], 'customers' => [CustomerResource::class], 'vehicles' => [VehicleResource::class],
            'quotes' => [QuoteResource::class], 'appointments' => [AppointmentResource::class],
            'work orders' => [WorkOrderResource::class], 'claims' => [ClaimResource::class],
        ];
    }

    #[DataProvider('resources')]
    public function test_index_and_create_pages_render_for_a_manager_and_are_forbidden_for_a_limited_user(string $resource): void
    {
        $this->asManager();
        $this->get($resource::getUrl('index'))->assertOk();
        $this->get($resource::getUrl('create'))->assertOk();

        $this->asLimited();
        $this->get($resource::getUrl('index'))->assertForbidden();
        $this->get($resource::getUrl('create'))->assertForbidden();
    }

    public function test_view_and_edit_pages_render(): void
    {
        $this->asManager();

        $records = [
            LeadResource::class => Lead::factory()->create(),
            CustomerResource::class => Customer::factory()->create(),
            VehicleResource::class => Vehicle::factory()->create(),
            QuoteResource::class => Quote::factory()->create(),
            WorkOrderResource::class => WorkOrder::factory()->create(),
            ClaimResource::class => Claim::factory()->create(),
        ];

        foreach ($records as $resource => $record) {
            $this->get($resource::getUrl('view', ['record' => $record]))->assertOk();
            $this->get($resource::getUrl('edit', ['record' => $record]))->assertOk();
        }

        $this->asLimited();

        foreach ($records as $resource => $record) {
            $this->get($resource::getUrl('view', ['record' => $record]))->assertForbidden();
            $this->get($resource::getUrl('edit', ['record' => $record]))->assertForbidden();
        }
    }

    public function test_configuration_resources_require_settings_manage(): void
    {
        foreach ([PipelineStageResource::class, InsurerResource::class, ClaimDocumentTypeResource::class] as $resource) {
            $this->actingAs($this->userWithRole('admin'))->get($resource::getUrl('index'))->assertOk();
            $this->asManager()->get($resource::getUrl('index'))->assertForbidden();
        }
    }

    public function test_custom_pages_render_and_are_permission_aware(): void
    {
        $this->asManager();
        foreach ([Dashboard::class, LeadKanban::class, AppointmentCalendar::class, MyTasks::class] as $page) {
            $this->get($page::getUrl())->assertOk();
        }

        $this->asLimited();
        $this->get(Dashboard::getUrl())->assertOk();
        $this->get(MyTasks::getUrl())->assertOk();
        $this->get(LeadKanban::getUrl())->assertForbidden();
        $this->get(AppointmentCalendar::getUrl())->assertForbidden();
    }
}
