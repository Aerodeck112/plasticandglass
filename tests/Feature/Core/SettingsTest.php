<?php

namespace Tests\Feature\Core;

use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use Tests\TestCase;

class SettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_set_and_get_with_types_and_defaults(): void
    {
        $this->assertNull(settings('company.phone'));
        $this->assertSame('n/a', settings('company.phone', 'n/a'));

        settings()->set('company.phone', '0700000000');
        settings()->set('backup.keep_last', 7);
        settings()->set('ai.enabled', false);
        settings()->set('company.schedule', ['mon' => ['09:00', '17:00']]);
        settings()->set('seo.nested.key', 'deep');

        $this->assertSame('0700000000', settings('company.phone'));
        $this->assertSame(7, settings('backup.keep_last'));
        $this->assertFalse(settings('ai.enabled', true));
        $this->assertSame(['mon' => ['09:00', '17:00']], settings('company.schedule'));
        $this->assertSame('deep', settings('seo.nested.key'));
        $this->assertInstanceOf(Settings::class, settings());
    }

    public function test_blank_values_fall_back_to_default(): void
    {
        settings()->set('company.email', '');
        settings()->set('company.cui', null);

        $this->assertNull(settings('company.email'));
        $this->assertSame('x', settings('company.email', 'x'));
        $this->assertSame('x', settings('company.cui', 'x'));
        $this->assertFalse(settings()->has('company.email'));
        $this->assertTrue(settings()->exists('company.email'));
        $this->assertFalse(settings()->exists('company.unknown'));
    }

    public function test_update_overwrites_and_keeps_a_single_row(): void
    {
        settings()->set('company.name', 'A');
        settings()->set('company.name', 'B');

        $this->assertSame('B', settings('company.name'));
        $this->assertSame(1, DB::table('settings')->where('group', 'company')->where('key', 'name')->count());
    }

    public function test_encrypted_values_are_not_stored_in_plain_text(): void
    {
        settings()->setEncrypted('mail.smtp_password', 's3cret-pass');

        $row = DB::table('settings')->where('group', 'mail')->where('key', 'smtp_password')->first();

        $this->assertTrue((bool) $row->is_encrypted);
        $this->assertStringNotContainsString('s3cret-pass', $row->value);
        $this->assertSame('s3cret-pass', settings('mail.smtp_password'));
        $this->assertTrue(settings()->isEncrypted('mail.smtp_password'));

        // The cached copy must not contain the plain secret either.
        $this->assertStringNotContainsString('s3cret-pass', serialize(Cache::get(config('platform.settings_cache_key'))));

        // Updating without the flag keeps the value encrypted.
        settings()->set('mail.smtp_password', 'new-pass');
        $row = DB::table('settings')->where('group', 'mail')->where('key', 'smtp_password')->first();
        $this->assertTrue((bool) $row->is_encrypted);
        $this->assertStringNotContainsString('new-pass', $row->value);
        $this->assertSame('new-pass', settings('mail.smtp_password'));

        // group() hides secrets unless explicitly requested.
        settings()->set('mail.from_name', 'Plastic and Glass');
        $this->assertSame(['from_name' => 'Plastic and Glass'], settings()->group('mail'));
        $this->assertSame('new-pass', settings()->group('mail', true)['smtp_password']);
    }

    public function test_undecryptable_value_returns_default_instead_of_throwing(): void
    {
        DB::table('settings')->insert(['group' => 'ai', 'key' => 'api_key', 'value' => 'not-a-valid-payload', 'is_encrypted' => true]);

        $this->assertSame('fallback', settings('ai.api_key', 'fallback'));
    }

    public function test_values_are_cached_and_cache_is_busted_on_write(): void
    {
        settings()->set('company.city', 'Unu');
        $this->assertSame('Unu', settings('company.city'));

        // A fresh service instance (new request) reads from the cache, not the database.
        DB::table('settings')->where('key', 'city')->update(['value' => json_encode('Direct')]);
        $this->assertSame('Unu', (new Settings)->get('company.city'));

        DB::enableQueryLog();
        (new Settings)->get('company.city');
        $this->assertCount(0, DB::getQueryLog());
        DB::disableQueryLog();

        // Writing through the service busts the cache for everyone.
        settings()->set('company.county', 'Doi');
        $this->assertSame('Direct', (new Settings)->get('company.city'));

        settings()->forget('company.city');
        $this->assertNull((new Settings)->get('company.city'));
    }

    public function test_set_default_never_overwrites(): void
    {
        $this->assertTrue(settings()->setDefault('gdpr.policy_version', '1.0'));
        settings()->set('gdpr.policy_version', '2.0');
        $this->assertFalse(settings()->setDefault('gdpr.policy_version', '1.0'));

        $this->assertSame('2.0', settings('gdpr.policy_version'));
    }

    public function test_missing_table_does_not_throw(): void
    {
        Schema::drop('settings');
        Cache::flush();

        $this->assertNull(settings('company.name'));
        $this->assertSame('default', (new Settings)->get('company.name', 'default'));
        $this->assertSame([], (new Settings)->group('company'));
        $this->assertFalse((new Settings)->has('company.name'));
    }

    public function test_key_must_contain_a_group(): void
    {
        $this->expectException(InvalidArgumentException::class);

        settings()->set('nogroup', 'x');
    }
}
