<?php

namespace Tests\Feature\Crm;

use App\Enums\WorkOrderStatus;
use App\Filament\Pages\Crm\Dashboard;
use App\Filament\Pages\Crm\MyTasks;
use App\Filament\Resources\Crm\WorkOrders\Pages\CreateWorkOrder;
use App\Filament\Resources\Crm\WorkOrders\Pages\EditWorkOrder;
use App\Filament\Resources\Crm\WorkOrders\Pages\ListWorkOrders;
use App\Filament\Resources\Crm\WorkOrders\Pages\ViewWorkOrder;
use App\Filament\Resources\Crm\WorkOrders\WorkOrderResource;
use App\Filament\Widgets\CommercialPerformanceChart;
use App\Filament\Widgets\CrmKpiWidget;
use App\Filament\Widgets\EmployeeActivityWidget;
use App\Filament\Widgets\LeadSourcesChart;
use App\Filament\Widgets\MyTasksWidget;
use App\Models\Appointment;
use App\Models\Claim;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\PipelineStage;
use App\Models\Quote;
use App\Models\Task;
use App\Models\WorkOrder;
use App\Notifications\Crm\CrmAlertNotification;
use App\Services\Crm\DashboardStats;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

class WorkOrdersTasksDashboardTest extends CrmTestCase
{
    public function test_a_work_order_is_created_with_items_and_costs_are_calculated(): void
    {
        $this->asManager();

        Livewire::test(CreateWorkOrder::class)
            ->fillForm([
                'title' => 'Reparație bară față',
                'items' => [
                    ['type' => 'labor', 'description' => 'Manoperă', 'quantity' => 3, 'unit_price' => 100],
                    ['type' => 'material', 'description' => 'Vopsea', 'quantity' => 1, 'unit_price' => 250.50],
                ],
            ])
            ->call('create')->assertHasNoFormErrors();

        $order = WorkOrder::query()->where('title', 'Reparație bară față')->firstOrFail();
        $this->assertStringStartsWith('PG-', $order->number);
        $this->assertEquals(300.00, (float) $order->labor_cost);
        $this->assertEquals(250.50, (float) $order->materials_cost);
        $this->assertEquals(550.50, (float) $order->total_cost);
    }

    public function test_status_changes_go_through_the_history_and_done_items_are_stamped(): void
    {
        $order = WorkOrder::factory()->create();
        $this->asManager();

        Livewire::test(ViewWorkOrder::class, ['record' => $order->getKey()])
            ->callAction('changeStatus', ['status' => 'in_progress', 'note' => 'Au sosit piesele'])->assertHasNoActionErrors();

        $this->assertSame(WorkOrderStatus::InProgress, $order->refresh()->status);
        $this->assertDatabaseHas('work_order_status_changes', ['work_order_id' => $order->id, 'to_status' => 'in_progress', 'user_id' => $this->manager->id]);

        Livewire::test(EditWorkOrder::class, ['record' => $order->getKey()])
            ->fillForm(['items' => [['type' => 'labor', 'description' => 'Polish', 'quantity' => 1, 'unit_price' => 80, 'is_done' => true]]])
            ->call('save')->assertHasNoFormErrors();

        $item = $order->items()->firstOrFail();
        $this->assertTrue((bool) $item->is_done);
        $this->assertSame($this->manager->id, $item->done_by);
        $this->assertNotNull($item->done_at);
    }

    public function test_work_orders_respect_permissions_and_the_pdf_route_is_authorised(): void
    {
        $order = WorkOrder::factory()->create();

        // reception: work_orders.view only
        $this->actingAs($this->userWithRole('reception'));
        Livewire::test(ListWorkOrders::class)->assertCanSeeTableRecords([$order]);
        Livewire::test(ViewWorkOrder::class, ['record' => $order->getKey()])->assertActionHidden('changeStatus');
        Livewire::test(CreateWorkOrder::class)->assertForbidden();
        Livewire::test(EditWorkOrder::class, ['record' => $order->getKey()])->assertForbidden();

        $response = $this->get(route('crm.work-orders.pdf', $order));
        $response->assertOk();
        $this->assertStringStartsWith('%PDF', $response->getContent());

        $this->asLimited();
        Livewire::test(ListWorkOrders::class)->assertForbidden();
        $this->get(route('crm.work-orders.pdf', $order))->assertForbidden();

        $this->asManager();
        $this->assertCount(1, WorkOrderResource::getGlobalSearchResults($order->number));
    }

    public function test_my_tasks_page_lists_only_own_tasks_and_completes_them(): void
    {
        $mine = Task::factory()->create(['assigned_to' => $this->manager->id, 'title' => 'A mea', 'due_at' => now()->subDay()]);
        $theirs = Task::factory()->create(['assigned_to' => $this->limited->id, 'title' => 'A altcuiva']);
        $this->asManager();

        Livewire::test(MyTasks::class)
            ->assertCanSeeTableRecords([$mine])->assertCanNotSeeTableRecords([$theirs])
            ->assertSee('Întârziată')
            ->callAction(TestAction::make('complete')->table($mine));

        $this->assertNotNull($mine->refresh()->completed_at);

        // the other user's task cannot be reached through my page
        $this->expectException(\Throwable::class);
        Livewire::test(MyTasks::class)->callAction(TestAction::make('complete')->table($theirs));
    }

    public function test_a_personal_task_can_be_created_and_the_assignee_is_notified(): void
    {
        Notification::fake();
        $this->asManager();

        Livewire::test(MyTasks::class)
            ->callAction(TestAction::make('create')->table(), ['title' => 'Verifică stocul', 'assigned_to' => $this->limited->id, 'priority' => 'normal'])
            ->assertHasNoActionErrors();

        $this->assertDatabaseHas('tasks', ['title' => 'Verifică stocul', 'assigned_to' => $this->limited->id, 'created_by' => $this->manager->id]);
        Notification::assertSentTo($this->limited, CrmAlertNotification::class);
        Notification::assertNotSentTo($this->manager, CrmAlertNotification::class);
    }

    public function test_dashboard_statistics_are_computed_from_the_database(): void
    {
        $won = PipelineStage::query()->where('key', 'won')->firstOrFail();
        $lost = PipelineStage::query()->where('key', 'lost')->firstOrFail();

        Lead::factory()->count(2)->create(['type' => 'quote', 'utm_source' => 'google']);
        Lead::factory()->create(['type' => 'contact', 'source' => 'phone', 'contacted_at' => now()]);
        Lead::factory()->create(['created_at' => now()->subDays(60), 'contacted_at' => now()]);
        $closedWon = Lead::factory()->count(3)->create(['contacted_at' => now()]);
        $closedWon->each->moveToStage($won, $this->manager);
        Lead::factory()->create(['contacted_at' => now()])->moveToStage($lost, $this->manager);

        Quote::factory()->create(['sent_at' => now(), 'accepted_at' => now(), 'total' => '1500.00', 'status' => 'accepted']);
        Quote::factory()->create(['sent_at' => now(), 'status' => 'sent']);
        Appointment::factory()->create(['starts_at' => now()->startOfDay()->addHours(12), 'status' => 'confirmed']);
        Appointment::factory()->create(['starts_at' => now()->startOfDay()->addHours(13), 'status' => 'cancelled']);
        WorkOrder::factory()->create();
        Claim::factory()->create();
        Task::factory()->create(['assigned_to' => $this->manager->id, 'due_at' => now()->subHour()]);

        $stats = app(DashboardStats::class);

        $leads = $stats->leads('30d');
        $this->assertSame(7, $leads['new']);
        $this->assertSame(6, $leads['quote_requests']);
        $this->assertSame(2, $leads['uncontacted']);
        $this->assertSame(['won' => 3, 'lost' => 1, 'rate' => 75.0], $stats->conversion('30d'));
        $this->assertSame(1, $stats->appointments()['today']);
        $this->assertSame(['sent' => 2, 'accepted' => 1, 'accepted_value' => 1500.0], $stats->quotes('30d'));
        $this->assertSame(1, $stats->workOrders('30d')['in_progress']);
        $this->assertSame(1, $stats->openClaims());
        $this->assertSame(['open' => 1, 'overdue' => 1, 'today' => 1], $stats->myTasks($this->manager));
        $this->assertSame(2, $stats->sources('30d')['google']);
        $this->assertSame(1500.0, $stats->acceptedValueByMonth(12)[now()->format('Y-m')]);
        $this->assertCount(12, $stats->acceptedValueByMonth(12));

        $activity = collect($stats->employeeActivity('30d'))->firstWhere('user', $this->manager->name);
        $this->assertSame(4, $activity['stage_moves']);
    }

    public function test_dashboard_renders_widgets_and_hides_what_the_user_may_not_see(): void
    {
        Lead::factory()->create();
        Customer::factory()->create();
        $this->asManager();

        $this->get(Dashboard::getUrl())->assertOk()->assertSee('Panou de control');

        Livewire::test(CrmKpiWidget::class)
            ->assertSee('Lead-uri noi')->assertSee('Oferte acceptate')->assertSee('Clienți activi')->assertSee('Dosare de daună deschise')
            ->assertSee('Rata de conversie')->assertSee('Sarcinile mele')
            ->assertDontSee('Prospecte B2B'); // service-manager has no prospects.view

        $this->actingAs($this->userWithRole('b2b-agent'));
        Livewire::test(CrmKpiWidget::class)->assertSee('Prospecte B2B')->assertDontSee('Dosare de daună deschise')->assertDontSee('Programări azi');

        $this->asLimited();
        Livewire::test(CrmKpiWidget::class)->assertDontSee('Lead-uri noi')->assertDontSee('Clienți activi')->assertSee('Sarcinile mele');
        $this->assertFalse(LeadSourcesChart::canView());
        $this->assertFalse(CommercialPerformanceChart::canView());
        $this->assertFalse(EmployeeActivityWidget::canView());
        $this->assertTrue(MyTasksWidget::canView());

        $this->asManager();
        $this->assertTrue(LeadSourcesChart::canView());
        Livewire::test(LeadSourcesChart::class)->assertOk();
        Livewire::test(CommercialPerformanceChart::class)->assertOk();
        Livewire::test(EmployeeActivityWidget::class)->assertOk()->assertSee('Activitatea angajaților');
        Livewire::test(MyTasksWidget::class)->assertOk();
    }

    public function test_the_period_filter_changes_the_kpis(): void
    {
        Lead::factory()->create(['created_at' => now()->subDays(10)]);
        $this->asManager();

        $this->assertSame(1, app(DashboardStats::class)->leads('30d')['new']);
        $this->assertSame(0, app(DashboardStats::class)->leads('7d')['new']);

        Livewire::test(CrmKpiWidget::class, ['pageFilters' => ['period' => '7d']])->assertSee('ultimele 7 zile');
    }

    public function test_a_user_without_dashboard_permission_is_refused(): void
    {
        $user = \App\Models\User::factory()->create(['is_active' => true]);
        $user->givePermissionTo('admin.access');

        $this->actingAs($user)->get(Dashboard::getUrl())->assertForbidden();
    }
}
