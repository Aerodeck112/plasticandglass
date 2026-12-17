<?php

namespace Tests\Unit\Platform;

use App\Platform\Support\EnvWriter;
use Dotenv\Dotenv;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class EnvWriterTest extends TestCase
{
    private string $path;

    protected function setUp(): void
    {
        parent::setUp();
        $this->path = sys_get_temp_dir().'/pg-env-'.bin2hex(random_bytes(6)).'/.env';
    }

    protected function tearDown(): void
    {
        @unlink($this->path);
        @rmdir(dirname($this->path));
        parent::tearDown();
    }

    public static function trickyValues(): array
    {
        return [
            'spaces' => ['Plastic and Glass'],
            'hash' => ['pa#ss word # not a comment'],
            'quotes' => ['a"b\'c'],
            'dollar' => ['pa$$w0rd${APP_KEY}$(id)'],
            'backslash' => ['C:\\temp\\n\\"x'],
            'trailing backslash' => ['secret\\'],
            'equals' => ['a=b=c'],
            'injection attempt' => ['x" APP_DEBUG=true #'],
            'backticks' => ['`whoami`'],
            'unicode' => ['Parolă șțăîâ €'],
            'empty' => [''],
            'simple' => ['mysql'],
        ];
    }

    #[DataProvider('trickyValues')]
    public function test_values_round_trip_through_phpdotenv_and_the_own_parser(string $value): void
    {
        $writer = new EnvWriter($this->path);
        $writer->write(['APP_DEBUG' => false, 'DB_PASSWORD' => $value, 'APP_NAME' => 'x']);

        $contents = (string) file_get_contents($this->path);
        $parsed = Dotenv::parse($contents);

        $this->assertSame($value, $parsed['DB_PASSWORD']);
        $this->assertSame('false', $parsed['APP_DEBUG']);
        $this->assertSame($value, $writer->read()['DB_PASSWORD']);
        $this->assertSame(3, count($parsed), 'no extra variables may be introduced');
    }

    #[DataProvider('controlCharacterValues')]
    public function test_control_characters_are_refused(string $value): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new EnvWriter($this->path))->write(['DB_PASSWORD' => $value]);
    }

    public static function controlCharacterValues(): array
    {
        return [["a\nAPP_DEBUG=true"], ["a\rAPP_DEBUG=true"], ["a\0b"], ["tab\tbed"]];
    }

    public function test_invalid_keys_are_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new EnvWriter($this->path))->write(["APP_DEBUG=true\nX" => '1']);
    }

    public function test_existing_lines_are_replaced_and_other_content_is_kept(): void
    {
        @mkdir(dirname($this->path), 0755, true);
        file_put_contents($this->path, "# comment\nAPP_NAME=Old\nKEEP_ME=\"yes sir\"\n# DB_HOST=commented\n");

        $writer = new EnvWriter($this->path);
        $writer->write(['APP_NAME' => 'New Name', 'DB_HOST' => 'localhost', 'EXTRA' => 5]);
        $writer->write(['APP_NAME' => 'Newer']);

        $contents = (string) file_get_contents($this->path);
        $parsed = Dotenv::parse($contents);

        $this->assertSame(['APP_NAME' => 'Newer', 'KEEP_ME' => 'yes sir', 'DB_HOST' => 'localhost', 'EXTRA' => '5'], $parsed);
        $this->assertStringContainsString('# comment', $contents);
        $this->assertSame(1, substr_count($contents, 'APP_NAME='));
        $this->assertSame('0600', substr(sprintf('%o', fileperms($this->path)), -4));
        $this->assertSame([], glob(dirname($this->path).'/.*.tmp') ?: []);
    }
}
