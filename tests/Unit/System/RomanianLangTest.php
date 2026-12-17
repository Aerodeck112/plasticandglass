<?php

namespace Tests\Unit\System;

use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class RomanianLangTest extends TestCase
{
    public function test_application_locale_is_romanian(): void
    {
        $this->assertSame('ro', app()->getLocale());
    }

    public function test_validation_messages_are_romanian(): void
    {
        $validator = Validator::make(
            ['email' => 'gresit', 'varsta' => 'abc', 'parola' => 'x'],
            ['nume' => 'required', 'email' => 'email', 'varsta' => 'integer', 'parola' => 'min:8'],
        );

        $messages = $validator->errors();
        $this->assertSame('Câmpul nume este obligatoriu.', $messages->first('nume'));
        $this->assertStringContainsString('adresă de e-mail validă', $messages->first('email'));
        $this->assertStringContainsString('număr întreg', $messages->first('varsta'));
        $this->assertStringContainsString('cel puțin 8', $messages->first('parola'));
    }

    public function test_base_lang_files_cover_every_framework_key(): void
    {
        foreach (['validation', 'auth', 'passwords', 'pagination'] as $file) {
            $ro = require lang_path("ro/{$file}.php");
            $en = require base_path("vendor/laravel/framework/src/Illuminate/Translation/lang/en/{$file}.php");

            $missing = array_diff(array_keys($en), array_keys($ro));
            $this->assertSame([], array_values($missing), "{$file}: missing keys");

            foreach ($en as $key => $value) {
                if (is_array($value) && $key !== 'custom' && $key !== 'attributes') {
                    $this->assertSame([], array_values(array_diff(array_keys($value), array_keys((array) $ro[$key]))), "{$file}.{$key}");
                }
            }
        }

        $this->assertStringContainsString('autentificare', __('auth.failed'));
        $this->assertNotSame('passwords.reset', __('passwords.reset'));
        $this->assertNotSame('pagination.next', __('pagination.next'));
    }

    public function test_every_system_translation_key_used_in_code_exists(): void
    {
        $files = array_merge(
            glob(app_path('Filament/{Pages,Resources}/System/{*,*/*,*/*/*}.php'), GLOB_BRACE) ?: [],
            glob(app_path('Services/{System,Gdpr,Analytics}/*.php'), GLOB_BRACE) ?: [],
            glob(app_path('{Http/Controllers/Gdpr,Console/Commands/System,Mail/System}/*.php'), GLOB_BRACE) ?: [],
            glob(resource_path('views/{filament/system,emails/system,emails/layouts}/{*,*/*}.blade.php'), GLOB_BRACE) ?: [],
        );

        $this->assertGreaterThan(40, count($files));
        $missing = [];

        foreach ($files as $file) {
            preg_match_all('/[\'"](system\.[a-z0-9_]+(?:\.[a-z0-9_]+)+)[\'"]/', (string) file_get_contents($file), $matches);

            foreach (array_unique($matches[1]) as $key) {
                if (! str_ends_with($key, '.') && ! \Illuminate\Support\Facades\Lang::has($key, 'ro')) {
                    $missing[] = $key.' ('.basename($file).')';
                }
            }
        }

        $this->assertSame([], $missing);
    }
}
