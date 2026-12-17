<?php

namespace Tests\Feature\Core;

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\Quote;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuditableTest extends TestCase
{
    use RefreshDatabase;

    public function test_create_update_delete_restore_are_logged(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $customer = Customer::factory()->create(['city' => 'Unu']);

        $created = AuditLog::query()->where('action', 'customer.created')->sole();
        $this->assertSame($user->id, $created->user_id);
        $this->assertSame($customer->getMorphClass(), $created->subject_type);
        $this->assertSame($customer->id, $created->subject_id);
        $this->assertSame('Unu', $created->new_values['city']);
        $this->assertNull($created->old_values);
        $this->assertTrue($created->subject->is($customer));

        $customer->update(['city' => 'Doi']);

        $updated = AuditLog::query()->where('action', 'customer.updated')->sole();
        $this->assertSame(['city' => 'Unu'], $updated->old_values);
        $this->assertSame(['city' => 'Doi'], $updated->new_values);

        // saving without changes logs nothing
        $customer->save();
        $this->assertSame(1, AuditLog::query()->where('action', 'customer.updated')->count());

        $customer->delete(); // soft delete
        $this->assertSame(1, AuditLog::query()->where('action', 'customer.trashed')->count());

        $customer->restore();
        $this->assertSame(1, AuditLog::query()->where('action', 'customer.restored')->count());

        $customer->forceDelete();
        $this->assertSame(1, AuditLog::query()->where('action', 'customer.deleted')->count());

        $this->assertGreaterThanOrEqual(5, $customer->auditLogs()->count());
    }

    public function test_sensitive_attributes_are_never_logged(): void
    {
        $user = User::factory()->create(['name' => 'Test User']);
        $user->forceFill([
            'password' => 'another-secret-password',
            'remember_token' => 'remember-me-token',
            'app_authentication_secret' => 'TOTPSECRET',
            'name' => 'Renamed',
        ])->save();

        $quote = Quote::factory()->create();
        $quote->issuePublicToken();

        $logs = AuditLog::query()->get();
        $this->assertTrue($logs->where('action', 'user.created')->isNotEmpty());

        foreach ($logs as $log) {
            foreach ([(array) $log->old_values, (array) $log->new_values, (array) $log->meta] as $values) {
                foreach (array_keys($values) as $key) {
                    $this->assertFalse(Audit::isSensitive($key), "Sensitive key [{$key}] was logged by [{$log->action}].");
                }
            }

            $raw = json_encode([$log->old_values, $log->new_values, $log->meta]);
            $this->assertStringNotContainsString('TOTPSECRET', $raw);
            $this->assertStringNotContainsString('remember-me-token', $raw);
            $this->assertStringNotContainsString('another-secret-password', $raw);
        }

        $updated = AuditLog::query()->where('action', 'user.updated')->sole();
        $this->assertSame(['name' => 'Renamed'], $updated->new_values);
        $this->assertSame(['name' => 'Test User'], $updated->old_values);
    }

    public function test_audit_helper_records_manual_actions_and_sanitises_meta(): void
    {
        $user = User::factory()->create();
        $lead = Lead::factory()->create();

        $this->actingAs($user);

        $log = audit('lead.exported', $lead, ['format' => 'csv', 'api_token' => 'abc', 'nested' => ['password' => 'x', 'ok' => 1]]);

        $this->assertInstanceOf(AuditLog::class, $log);
        $this->assertSame('lead.exported', $log->action);
        $this->assertSame($user->id, $log->user_id);
        $this->assertTrue($log->subject->is($lead));
        $this->assertSame(['format' => 'csv', 'nested' => ['ok' => 1]], $log->fresh()->meta);
        $this->assertNotNull($log->created_at);

        $system = audit('system.maintenance');
        $this->assertNull($system->subject_type);
        $this->assertNull($system->meta);
    }

    public function test_without_auditing_silences_model_events(): void
    {
        $before = AuditLog::query()->count();

        Customer::withoutAuditing(fn () => Customer::factory()->create());

        $this->assertSame($before, AuditLog::query()->count());

        Customer::factory()->create();
        $this->assertSame($before + 1, AuditLog::query()->count());
    }
}
