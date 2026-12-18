<?php

namespace Tests\Feature\Core;

use App\Models\ClaimDocumentType;
use App\Models\Customer;
use App\Models\Department;
use App\Models\Insurer;
use App\Models\Lead;
use App\Models\Menu;
use App\Models\MenuItem;
use App\Models\PipelineStage;
use App\Models\Testimonial;
use App\Models\User;
use App\Support\Schema\SeoColumns;
use Database\Seeders\BaseDataSeeder;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SchemaAndSeedersTest extends TestCase
{
    use RefreshDatabase;

    public const TABLES = [
        'users', 'password_reset_tokens', 'sessions', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs', 'notifications',
        'roles', 'permissions', 'model_has_roles', 'model_has_permissions', 'role_has_permissions',
        'settings', 'audit_logs', 'sequences',
        'media', 'services', 'pages', 'menus', 'menu_items', 'slides', 'banners', 'home_sections', 'faqs', 'gallery_albums', 'gallery_items',
        'portfolio_items', 'before_afters', 'post_categories', 'posts', 'testimonials', 'redirects',
        'form_definitions', 'form_submissions',
        'customers', 'vehicles', 'pipeline_stages', 'leads', 'lead_stage_changes', 'notes', 'tasks', 'communications', 'attachments',
        'quotes', 'quote_items', 'quote_versions',
        'departments', 'resources', 'appointments',
        'work_orders', 'work_order_items', 'work_order_status_changes',
        'insurers', 'claim_document_types', 'claims', 'claim_status_changes', 'document_extractions',
        'portal_tokens',
        'prospect_sources', 'prospects', 'prospecting_runs',
        'email_lists', 'email_contacts', 'email_contact_list', 'email_templates', 'email_campaigns', 'email_sends', 'email_suppressions',
        'ai_knowledge_entries', 'ai_conversations', 'ai_messages', 'ai_usage_logs',
        'consent_logs', 'gdpr_requests',
        'backups', 'update_logs', 'cron_runs', 'analytics_events',
    ];

    public function test_all_tables_exist_after_migrating(): void
    {
        foreach (self::TABLES as $table) {
            $this->assertTrue(Schema::hasTable($table), "Table [{$table}] is missing.");
        }
    }

    public function test_key_columns_exist(): void
    {
        $this->assertTrue(Schema::hasColumns('users', ['phone', 'is_active', 'last_login_at', 'app_authentication_secret', 'app_authentication_recovery_codes']));
        $this->assertTrue(Schema::hasColumns('roles', ['label']));

        foreach (['pages', 'services', 'portfolio_items', 'posts'] as $table) {
            $this->assertTrue(Schema::hasColumns($table, SeoColumns::COLUMNS), "SEO columns missing on [{$table}].");
        }

        $this->assertTrue(Schema::hasColumns('leads', ['reference', 'contact_name', 'contact_email', 'contact_phone', 'utm_source', 'utm_content', 'deleted_at']));
        $this->assertTrue(Schema::hasColumns('quotes', ['number', 'vat_rate', 'public_token_hash', 'accepted_ip']));
        $this->assertTrue(Schema::hasColumns('claims', ['number', 'insurer_claim_number', 'guilty_party_details', 'deleted_at']));
        $this->assertTrue(Schema::hasColumns('attachments', ['attachable_type', 'attachable_id', 'sha256', 'category', 'uploaded_via', 'deleted_at']));
        $this->assertTrue(Schema::hasColumns('email_sends', ['campaign_id', 'contact_id', 'tracking_token']));
    }

    public function test_migrations_can_be_rolled_back_and_rerun(): void
    {
        $this->artisan('migrate:rollback')->assertSuccessful();

        $this->assertFalse(Schema::hasTable('leads'));

        $this->artisan('migrate')->assertSuccessful();

        $this->assertTrue(Schema::hasTable('leads'));
    }

    public function test_base_data_seeder_creates_base_data_and_is_idempotent(): void
    {
        $this->seed(BaseDataSeeder::class);

        $counts = fn (): array => [
            'stages' => PipelineStage::query()->count(),
            'doc_types' => ClaimDocumentType::query()->count(),
            'departments' => Department::query()->count(),
            'menus' => Menu::query()->count(),
            'settings' => DB::table('settings')->count(),
            'roles' => DB::table('roles')->count(),
            'permissions' => DB::table('permissions')->count(),
            'role_permissions' => DB::table('role_has_permissions')->count(),
        ];

        $first = $counts();

        $this->assertSame(11, $first['stages']);
        $this->assertSame(8, $first['doc_types']);
        $this->assertSame(5, $first['departments']);
        $this->assertSame(4, $first['menus']);
        $this->assertSame(9, $first['roles']);

        // an administrator's changes survive re-seeding
        PipelineStage::findByKey('new')->update(['name' => 'Redenumit']);
        settings()->set('company.phone', '0700000000');

        $this->seed(BaseDataSeeder::class);

        $this->assertSame($first, $counts());
        $this->assertSame('Redenumit', PipelineStage::findByKey('new')->name);
        $this->assertSame('0700000000', settings('company.phone'));
    }

    public function test_pipeline_has_expected_stages(): void
    {
        $this->seed(BaseDataSeeder::class);

        $this->assertSame(
            ['Lead nou', 'Contactat', 'Evaluare necesară', 'Ofertă în pregătire', 'Ofertă trimisă', 'Negociere', 'Ofertă acceptată', 'Programat', 'Lucrare în desfășurare', 'Finalizat', 'Pierdut'],
            PipelineStage::query()->ordered()->pluck('name')->all(),
        );
        $this->assertSame('new', PipelineStage::defaultStage()->key);
        $this->assertSame(['won'], PipelineStage::query()->where('is_won', true)->pluck('key')->all());
        $this->assertSame(['lost'], PipelineStage::query()->where('is_lost', true)->pluck('key')->all());
        $this->assertSame(['Tinichigerie', 'Vopsitorie', 'Parbrize', 'Mecanică', 'Diagnoză'], Department::query()->orderBy('sort_order')->pluck('name')->all());
    }

    public function test_base_data_seeder_seeds_no_company_facts_users_insurers_or_testimonials(): void
    {
        $this->seed(BaseDataSeeder::class);

        $this->assertSame('Plastic and Glass', settings('company.name'));
        $this->assertSame('https://www.plasticandglass.ro', settings('company.website'));

        foreach (['phone', 'phone_alt', 'whatsapp', 'email', 'address', 'city', 'county', 'postal_code', 'schedule', 'cui', 'reg_com', 'geo_lat', 'geo_lng', 'vat_rate', 'legal_name', 'iban'] as $key) {
            $this->assertTrue(settings()->exists('company.'.$key), "company.{$key} should be registered");
            $this->assertNull(settings('company.'.$key), "company.{$key} must start empty");
        }

        // secrets are registered as encrypted and empty
        $this->assertTrue(settings()->isEncrypted('mail.smtp_password'));
        $this->assertTrue(settings()->isEncrypted('ai.api_key'));
        $this->assertNull(settings('mail.smtp_password'));

        $this->assertSame(0, User::query()->count());
        $this->assertSame(0, Insurer::query()->count());
        $this->assertSame(0, Testimonial::query()->count());
        $this->assertSame(0, Customer::query()->count());
        $this->assertSame(0, Lead::query()->count());
        $this->assertSame(0, MenuItem::query()->count());
    }

    public function test_database_seeder_builds_a_complete_dev_site_and_is_idempotent(): void
    {
        $counts = fn (): array => collect([
            'roles', 'permissions', 'settings', 'pipeline_stages', 'menus', 'menu_items', 'services', 'pages', 'home_sections',
            'slides', 'posts', 'faqs', 'redirects', 'form_definitions', 'ai_knowledge_entries', 'media',
        ])->filter(fn (string $table): bool => Schema::hasTable($table))
            ->mapWithKeys(fn (string $table): array => [$table => DB::table($table)->count()])->all();

        $this->seed(DatabaseSeeder::class);
        $first = $counts();

        // base data + forms + AI knowledge + real site content, but no users and no CRM records
        foreach (['roles', 'pipeline_stages', 'menus', 'menu_items', 'services', 'pages', 'home_sections', 'form_definitions'] as $table) {
            $this->assertGreaterThan(0, $first[$table], $table);
        }
        $this->assertGreaterThan(0, \App\Models\AiKnowledgeEntry::query()->count());
        $this->assertSame(0, $first['media'], 'the photo import is skipped under PHPUnit');
        $this->assertSame(0, User::query()->count());
        $this->assertSame(0, Lead::query()->count());
        $this->assertSame(0, Testimonial::query()->count());
        $this->assertSame(0, Insurer::query()->count());

        // an administrator's changes survive re-seeding, nothing is duplicated
        settings()->set('company.phone', '0700000000');
        $this->seed(DatabaseSeeder::class);

        $this->assertSame($first, $counts());
        $this->assertSame('0700000000', settings('company.phone'));
        $this->assertTrue(\Database\Seeders\InitialContentSeeder::$withMedia, 'the flag is restored');
    }

    public function test_demo_seeder_creates_clearly_fake_data_and_is_idempotent(): void
    {
        $this->seed(DemoDataSeeder::class);
        $this->seed(DemoDataSeeder::class);

        $this->assertSame(9, User::query()->count());
        $this->assertSame(3, Customer::query()->count());
        $this->assertSame(4, Lead::query()->count());
        $this->assertTrue(User::query()->where('email', 'super-admin@example.test')->sole()->isSuperAdmin());
        $this->assertSame(0, Testimonial::query()->count());
        $this->assertSame(0, Insurer::query()->count());

        foreach (Customer::all() as $customer) {
            $this->assertStringContainsString('Test', $customer->display_name);
            $this->assertStringEndsWith('.test', $customer->email);
        }
    }
}
