<?php

namespace Tests\Feature\Crm;

use App\Filament\Resources\Crm\Customers\CustomerResource;
use App\Filament\Resources\Crm\Customers\Pages\CreateCustomer;
use App\Filament\Resources\Crm\Customers\Pages\ListCustomers;
use App\Filament\Resources\Crm\Customers\Pages\ViewCustomer;
use App\Filament\Resources\Crm\Customers\RelationManagers\LeadsRelationManager;
use App\Filament\Resources\Crm\Customers\RelationManagers\PortalTokensRelationManager;
use App\Filament\Resources\Crm\Vehicles\Pages\CreateVehicle;
use App\Filament\Resources\Crm\Vehicles\Pages\EditVehicle;
use App\Filament\Resources\Crm\Vehicles\Pages\ViewVehicle;
use App\Filament\Resources\Crm\Vehicles\RelationManagers\InterventionsRelationManager;
use App\Filament\Resources\Crm\Vehicles\VehicleResource;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\PortalToken;
use App\Models\Vehicle;
use App\Models\WorkOrder;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;

class CustomersVehiclesTest extends CrmTestCase
{
    public function test_a_person_and_a_company_can_be_created(): void
    {
        $this->asManager();

        Livewire::test(CreateCustomer::class)
            ->fillForm(['type' => 'person', 'first_name' => 'Ion', 'last_name' => 'Popescu', 'phone' => '0722000111'])
            ->call('create')->assertHasNoFormErrors();
        $this->assertDatabaseHas('customers', ['first_name' => 'Ion', 'type' => 'person']);

        Livewire::test(CreateCustomer::class)
            ->fillForm(['type' => 'company', 'company_name' => ''])
            ->call('create')->assertHasFormErrors(['company_name']);

        Livewire::test(CreateCustomer::class)
            ->fillForm(['type' => 'company', 'company_name' => 'Flota Exemplu SRL', 'cui' => 'RO123'])
            ->call('create')->assertHasNoFormErrors();
        $this->assertDatabaseHas('customers', ['company_name' => 'Flota Exemplu SRL', 'type' => 'company']);
    }

    public function test_customers_list_and_view_are_denied_without_permission(): void
    {
        $customer = Customer::factory()->create();

        $this->asManager();
        Livewire::test(ListCustomers::class)->assertCanSeeTableRecords([$customer]);
        Livewire::test(ViewCustomer::class, ['record' => $customer->getKey()])->assertOk()->assertSee('GDPR');

        $this->asLimited();
        Livewire::test(ListCustomers::class)->assertForbidden();
        Livewire::test(ViewCustomer::class, ['record' => $customer->getKey()])->assertForbidden();

        // workshop-lead may view but not create
        $this->actingAs($this->userWithRole('workshop-lead'));
        Livewire::test(CreateCustomer::class)->assertForbidden();
    }

    public function test_customer_tabs_list_only_linked_records(): void
    {
        $customer = Customer::factory()->create();
        $mine = Lead::factory()->create(['customer_id' => $customer->id]);
        $foreign = Lead::factory()->create();
        $this->asManager();

        Livewire::test(LeadsRelationManager::class, ['ownerRecord' => $customer, 'pageClass' => ViewCustomer::class])
            ->assertCanSeeTableRecords([$mine])->assertCanNotSeeTableRecords([$foreign]);
    }

    public function test_portal_link_is_generated_hashed_shown_once_and_can_be_revoked(): void
    {
        $customer = Customer::factory()->create();
        $this->asManager();
        $owner = ['ownerRecord' => $customer, 'pageClass' => ViewCustomer::class];

        Livewire::test(PortalTokensRelationManager::class, $owner)
            ->callAction(TestAction::make('generate')->table(), ['days' => 7])
            ->assertHasNoActionErrors()->assertNotified('Link de acces generat – copiați-l acum');

        $token = PortalToken::query()->where('customer_id', $customer->id)->firstOrFail();
        $this->assertSame(64, strlen($token->token_hash));
        $this->assertTrue($token->isValid());
        $this->assertDatabaseHas('audit_logs', ['action' => 'portal.token_issued']);

        Livewire::test(PortalTokensRelationManager::class, $owner)->callAction(TestAction::make('revoke')->table($token));
        $this->assertFalse($token->refresh()->isValid());

        // reception: customers.view/update → allowed; workshop-lead: view only → hidden
        $this->actingAs($this->userWithRole('workshop-lead'));
        Livewire::test(PortalTokensRelationManager::class, $owner)->assertActionHidden(TestAction::make('generate')->table());
    }

    public function test_vehicle_plate_and_vin_are_validated_and_normalised(): void
    {
        $this->asManager();

        Livewire::test(CreateVehicle::class)
            ->fillForm(['plate' => 'b 123 abc', 'vin' => 'WVWZZZ1JZXW00000'])  // 16 chars
            ->call('create')->assertHasFormErrors(['vin']);

        Livewire::test(CreateVehicle::class)
            ->fillForm(['plate' => 'b 123 abc', 'vin' => 'WVWZZZ1JZXW00000O']) // contains O
            ->call('create')->assertHasFormErrors(['vin']);

        Livewire::test(CreateVehicle::class)
            ->fillForm(['plate' => 'b-123 abc', 'vin' => 'wvwzzz1jzxw000001', 'make' => 'VW'])
            ->call('create')->assertHasNoFormErrors();

        $this->assertDatabaseHas('vehicles', ['plate' => 'B123ABC', 'vin' => 'WVWZZZ1JZXW000001']);
    }

    public function test_duplicate_vin_is_rejected(): void
    {
        Vehicle::factory()->create(['vin' => 'WVWZZZ1JZXW000001']);
        $this->asManager();

        Livewire::test(CreateVehicle::class)
            ->fillForm(['plate' => 'CJ01XYZ', 'vin' => 'WVWZZZ1JZXW000001'])
            ->call('create')->assertHasFormErrors(['vin']);
    }

    public function test_vehicle_edit_denied_without_permission_and_history_lists_interventions(): void
    {
        $vehicle = Vehicle::factory()->create(['plate' => 'B99TST']);
        $order = WorkOrder::factory()->create(['vehicle_id' => $vehicle->id]);
        $foreign = WorkOrder::factory()->create();

        $this->asManager();
        Livewire::test(InterventionsRelationManager::class, ['ownerRecord' => $vehicle, 'pageClass' => ViewVehicle::class])
            ->assertCanSeeTableRecords([$order])->assertCanNotSeeTableRecords([$foreign]);

        // b2b-agent: vehicles.view only
        $this->actingAs($this->userWithRole('b2b-agent'));
        Livewire::test(ViewVehicle::class, ['record' => $vehicle->getKey()])->assertOk();
        Livewire::test(EditVehicle::class, ['record' => $vehicle->getKey()])->assertForbidden();
    }

    public function test_global_search_finds_customers_and_vehicles_by_unformatted_plate(): void
    {
        $customer = Customer::factory()->create(['last_name' => 'Zamfirescu']);
        Vehicle::factory()->create(['plate' => 'B123ABC']);
        $this->asManager();

        $this->assertCount(1, CustomerResource::getGlobalSearchResults('Zamfirescu'));
        $this->assertCount(1, VehicleResource::getGlobalSearchResults('b 123 abc'));

        $this->asLimited();
        $this->assertFalse(CustomerResource::canGloballySearch());
    }
}
