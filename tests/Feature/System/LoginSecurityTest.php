<?php

namespace Tests\Feature\System;

use App\Models\AuditLog;
use App\Services\System\LoginThrottle;
use App\Services\System\PasswordPolicy;
use App\Support\Settings;
use Filament\Auth\Pages\Login;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Livewire\Livewire;

class LoginSecurityTest extends SystemTestCase
{
    protected function attempt(string $email, string $password)
    {
        return Livewire::test(Login::class)
            ->fillForm(['email' => $email, 'password' => $password])
            ->call('authenticate');
    }

    public function test_failed_logins_are_audited_without_storing_the_password(): void
    {
        $user = $this->userWithRole('reception', ['email' => 'ana@example.test', 'password' => Hash::make('Parola-Corecta-1!')]);

        $this->attempt('ana@example.test', 'gresita-123')->assertHasErrors(['data.email']);
        $this->attempt('nimeni@example.test', 'orice-parola')->assertHasErrors(['data.email']);

        $known = AuditLog::query()->where('action', 'auth.failed')->where('subject_id', $user->id)->first();
        $this->assertNotNull($known);
        $this->assertSame('ana@example.test', $known->meta['email']);
        $this->assertTrue($known->meta['known_account']);

        $unknown = AuditLog::query()->where('action', 'auth.failed')->whereNull('subject_id')->first();
        $this->assertNotNull($unknown);
        $this->assertFalse($unknown->meta['known_account']);

        foreach (AuditLog::query()->where('action', 'auth.failed')->get() as $log) {
            $raw = json_encode($log->getAttributes());
            $this->assertStringNotContainsString('gresita-123', $raw);
            $this->assertStringNotContainsString('orice-parola', $raw);
        }
    }

    public function test_account_is_locked_after_the_configured_number_of_failures(): void
    {
        app(Settings::class)->set('security.login_max_attempts', 3);
        app(Settings::class)->set('security.login_lockout_minutes', 10);
        $user = $this->userWithRole('reception', ['email' => 'ana@example.test', 'password' => Hash::make('Parola-Corecta-1!')]);

        for ($i = 0; $i < 3; $i++) {
            $this->attempt('ana@example.test', 'gresita');
        }

        $this->assertTrue(app(LoginThrottle::class)->isLocked('ana@example.test'));
        $lock = AuditLog::query()->where('action', 'auth.lockout')->first();
        $this->assertNotNull($lock);
        $this->assertSame(10, $lock->meta['minutes']);
        $this->assertSame(3, AuditLog::query()->where('action', 'auth.failed')->count());

        // Even the correct password is refused while locked, with a Romanian message.
        $component = $this->attempt('ana@example.test', 'Parola-Corecta-1!');
        $component->assertHasErrors(['data.email']);
        $this->assertStringContainsString('blocată temporar', $component->errors()->first('data.email'));
        $this->assertGuest();
        $this->assertFalse(Auth::validate(['email' => 'ana@example.test', 'password' => 'x']));

        // Another account is not affected.
        $this->assertFalse(app(LoginThrottle::class)->isLocked($this->admin->email));

        // Lifting the lock lets the user in again.
        app(LoginThrottle::class)->clear('ana@example.test');
        $this->attempt('ana@example.test', 'Parola-Corecta-1!')->assertHasNoErrors();
        $this->assertAuthenticatedAs($user);
        $this->assertTrue(AuditLog::query()->where('action', 'auth.login')->where('user_id', $user->id)->exists());
    }

    public function test_successful_login_resets_the_failure_counter(): void
    {
        app(Settings::class)->set('security.login_max_attempts', 3);
        $this->userWithRole('reception', ['email' => 'ana@example.test', 'password' => Hash::make('Parola-Corecta-1!')]);

        $this->attempt('ana@example.test', 'gresita');
        $this->attempt('ana@example.test', 'gresita');
        $this->attempt('ana@example.test', 'Parola-Corecta-1!')->assertHasNoErrors();
        Auth::logout();

        $this->attempt('ana@example.test', 'gresita');
        $this->attempt('ana@example.test', 'gresita');
        $this->assertFalse(app(LoginThrottle::class)->isLocked('ana@example.test'));
    }

    public function test_admin_can_unlock_a_locked_user_from_the_users_list(): void
    {
        app(Settings::class)->set('security.login_max_attempts', 3);
        $user = $this->userWithRole('reception', ['email' => 'ana@example.test']);

        for ($i = 0; $i < 3; $i++) {
            $this->attempt('ana@example.test', 'gresita');
        }

        $this->actingAs($this->admin);
        Livewire::test(\App\Filament\Resources\System\UserResource\Pages\ListUsers::class)
            ->assertTableActionVisible('unlockLogin', $user)
            ->assertTableActionHidden('unlockLogin', $this->limited)
            ->callTableAction('unlockLogin', $user);

        $this->assertFalse(app(LoginThrottle::class)->isLocked('ana@example.test'));
        $this->assertTrue(AuditLog::query()->where('action', 'auth.lockout_cleared')->exists());
    }

    public function test_inactive_user_cannot_enter_the_panel(): void
    {
        $user = $this->userWithRole('admin', ['is_active' => false]);

        $this->actingAs($user)->get('/admin')->assertForbidden();
    }

    public function test_password_policy_follows_the_security_settings(): void
    {
        $check = fn (string $password): bool => Validator::make(['p' => $password], ['p' => PasswordPolicy::rule()])->passes();

        // Defaults: at least 10 characters, upper + lower case and a digit.
        $this->assertFalse($check('Scurta1'));
        $this->assertFalse($check('o parola lunga fara cifre'));
        $this->assertTrue($check('ParolaLunga12'));

        $settings = app(Settings::class);
        $settings->set('security.password_min_length', 14);
        $settings->set('security.password_require_symbols', true);

        $this->assertFalse($check('ParolaLunga12'));
        $this->assertFalse($check('ParolaLunga12345'));
        $this->assertTrue($check('Parola-Lunga-12345!'));

        $settings->set('security.password_require_mixed', false);
        $settings->set('security.password_require_symbols', false);
        $this->assertTrue($check('o parola lunga fara cifre'));

        // The floor cannot be configured away.
        $settings->set('security.password_min_length', 3);
        $this->assertSame(8, PasswordPolicy::minLength());
    }

    public function test_session_lifetime_setting_is_applied_at_boot(): void
    {
        app(Settings::class)->set('security.session_lifetime_minutes', 45);

        (new \App\Providers\Modules\SystemServiceProvider($this->app))->boot();

        $this->assertSame(45, config('session.lifetime'));
    }
}
