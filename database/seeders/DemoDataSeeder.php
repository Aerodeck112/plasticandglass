<?php

namespace Database\Seeders;

use App\Enums\AppointmentStatus;
use App\Enums\ClaimStatus;
use App\Enums\InsuranceType;
use App\Enums\LeadType;
use App\Enums\LineItemType;
use App\Enums\Priority;
use App\Enums\WorkOrderStatus;
use App\Models\Appointment;
use App\Models\Claim;
use App\Models\Customer;
use App\Models\Department;
use App\Models\Lead;
use App\Models\PipelineStage;
use App\Models\Quote;
use App\Models\Task;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\WorkOrder;
use App\Support\Permissions;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * LOCAL DEVELOPMENT / TEST DATA ONLY – never called by DatabaseSeeder or the installer.
 *
 *   php artisan db:seed --class=DemoDataSeeder
 *
 * Everything is obviously fake ("Client Test", "Firma Test SRL", *.example.test addresses, TEST plates).
 * Creates one user per role (password: "password"), e.g. super-admin@example.test.
 * Refuses to run in production.
 */
class DemoDataSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('DemoDataSeeder must never run in production.');
        }

        $this->call(BaseDataSeeder::class);

        $users = [];

        foreach (Permissions::ROLES as $role => $label) {
            $users[$role] = User::query()->firstOrCreate(
                ['email' => $role.'@example.test'],
                ['name' => 'Test '.$label, 'password' => 'password', 'is_active' => true, 'email_verified_at' => now()],
            );
            $users[$role]->syncRoles([$role]);
        }

        if (Customer::query()->where('email', 'client.test1@example.test')->exists()) {
            return; // demo records already present
        }

        $stage = fn (string $key): ?int => PipelineStage::findByKey($key)?->id;
        $department = Department::query()->orderBy('sort_order')->first();

        $person = Customer::factory()->create([
            'first_name' => 'Client', 'last_name' => 'Test Unu', 'email' => 'client.test1@example.test', 'phone' => '0700000001',
            'city' => 'Localitate Test', 'source' => 'demo', 'assigned_to' => $users['reception']->id,
        ]);
        $second = Customer::factory()->create([
            'first_name' => 'Client', 'last_name' => 'Test Doi', 'email' => 'client.test2@example.test', 'phone' => '0700000002', 'source' => 'demo',
        ]);
        $company = Customer::factory()->company()->create([
            'company_name' => 'Firma Test SRL', 'email' => 'office@firma-test.example.test', 'phone' => '0700000003', 'source' => 'demo',
        ]);

        $car1 = Vehicle::factory()->create(['customer_id' => $person->id, 'make' => 'Marcă Test', 'model' => 'Model A', 'plate' => 'B 001 TST', 'vin' => 'TESTVIN0000000001']);
        $car2 = Vehicle::factory()->create(['customer_id' => $second->id, 'make' => 'Marcă Test', 'model' => 'Model B', 'plate' => 'B 002 TST', 'vin' => 'TESTVIN0000000002']);
        $van = Vehicle::factory()->create(['customer_id' => $company->id, 'make' => 'Marcă Test', 'model' => 'Utilitară', 'plate' => 'B 003 TST', 'vin' => 'TESTVIN0000000003']);

        $leadNew = Lead::factory()->create([
            'title' => 'Solicitare test – înlocuire parbriz', 'type' => LeadType::Quote, 'source' => 'demo',
            'contact_name' => 'Vizitator Test', 'contact_email' => 'vizitator@example.test', 'contact_phone' => '0700000009',
            'pipeline_stage_id' => $stage('new'), 'priority' => Priority::High,
        ]);
        $leadQuote = Lead::factory()->create([
            'title' => 'Solicitare test – reparație bară', 'type' => LeadType::Quote, 'source' => 'demo',
            'customer_id' => $person->id, 'vehicle_id' => $car1->id, 'contact_name' => $person->display_name,
            'contact_email' => $person->email, 'contact_phone' => $person->phone,
            'pipeline_stage_id' => $stage('quote_sent'), 'assigned_to' => $users['reception']->id, 'estimated_value' => '1500.00',
        ]);
        $leadClaim = Lead::factory()->create([
            'title' => 'Solicitare test – dosar de daună', 'type' => LeadType::Claim, 'source' => 'demo', 'via_insurance' => true,
            'customer_id' => $second->id, 'vehicle_id' => $car2->id, 'contact_name' => $second->display_name,
            'contact_email' => $second->email, 'contact_phone' => $second->phone,
            'pipeline_stage_id' => $stage('needs_assessment'), 'assigned_to' => $users['claims-consultant']->id,
        ]);
        $leadFleet = Lead::factory()->create([
            'title' => 'Solicitare test – flotă', 'type' => LeadType::Fleet, 'source' => 'demo',
            'customer_id' => $company->id, 'vehicle_id' => $van->id, 'contact_name' => $company->display_name,
            'contact_email' => $company->email, 'contact_phone' => $company->phone,
            'pipeline_stage_id' => $stage('in_progress'), 'assigned_to' => $users['service-manager']->id,
        ]);

        $quote = Quote::factory()->create([
            'lead_id' => $leadQuote->id, 'customer_id' => $person->id, 'vehicle_id' => $car1->id,
            'title' => 'Ofertă test – reparație bară', 'created_by' => $users['reception']->id,
        ]);
        $quote->items()->create(['type' => LineItemType::Labor, 'description' => 'Manoperă test', 'quantity' => 3, 'unit' => 'ore', 'unit_price' => '150.00', 'sort_order' => 1]);
        $quote->items()->create(['type' => LineItemType::Material, 'description' => 'Materiale test', 'quantity' => 1, 'unit' => 'set', 'unit_price' => '420.00', 'discount_percent' => '10.00', 'sort_order' => 2]);
        $quote->recalculate();

        Claim::factory()->create([
            'lead_id' => $leadClaim->id, 'customer_id' => $second->id, 'vehicle_id' => $car2->id,
            'insurance_type' => InsuranceType::CASCO, 'insurer_name' => 'Asigurător Test', 'insurer_claim_number' => 'TEST-0001',
            'status' => ClaimStatus::DocumentsPending, 'assigned_to' => $users['claims-consultant']->id,
            'event_description' => 'Eveniment de test (date fictive).',
        ]);

        $workOrder = WorkOrder::factory()->create([
            'lead_id' => $leadFleet->id, 'customer_id' => $company->id, 'vehicle_id' => $van->id,
            'title' => 'Comandă de lucru test', 'status' => WorkOrderStatus::InProgress, 'started_at' => now()->subDay(),
            'assigned_to' => $users['workshop-lead']->id, 'department_id' => $department?->id,
        ]);
        $workOrder->items()->create(['type' => LineItemType::Labor, 'description' => 'Operațiune test 1', 'quantity' => 2, 'unit' => 'ore', 'is_done' => true, 'done_at' => now(), 'done_by' => $users['workshop-lead']->id, 'sort_order' => 1]);
        $workOrder->items()->create(['type' => LineItemType::Labor, 'description' => 'Operațiune test 2', 'quantity' => 1, 'unit' => 'ore', 'sort_order' => 2]);

        Appointment::factory()->create([
            'customer_id' => $person->id, 'vehicle_id' => $car1->id, 'lead_id' => $leadQuote->id,
            'title' => 'Programare test – evaluare', 'status' => AppointmentStatus::Confirmed,
            'assigned_to' => $users['reception']->id, 'department_id' => $department?->id, 'created_by' => $users['reception']->id,
        ]);

        Task::factory()->create([
            'taskable_type' => $leadNew->getMorphClass(), 'taskable_id' => $leadNew->id,
            'title' => 'Sarcină test – contactează clientul', 'assigned_to' => $users['reception']->id,
            'created_by' => $users['service-manager']->id, 'due_at' => now()->addDay(), 'priority' => Priority::High,
        ]);

        $leadNew->crmNotes()->create(['user_id' => $users['reception']->id, 'body' => 'Notă de test (date fictive).']);
    }
}
