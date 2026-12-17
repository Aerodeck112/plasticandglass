<?php

namespace Tests\Unit\Platform;

use App\Platform\Support\Semver;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SemverTest extends TestCase
{
    public function test_precedence_follows_the_semver_specification(): void
    {
        $ordered = ['1.0.0-alpha', '1.0.0-alpha.1', '1.0.0-alpha.beta', '1.0.0-beta', '1.0.0-beta.2', '1.0.0-beta.11', '1.0.0-rc.1', '1.0.0', '1.0.1', '1.2.0', '1.10.0', '2.0.0'];

        for ($i = 0; $i < count($ordered) - 1; $i++) {
            $this->assertSame(-1, Semver::compare($ordered[$i], $ordered[$i + 1]), $ordered[$i].' < '.$ordered[$i + 1]);
            $this->assertSame(1, Semver::compare($ordered[$i + 1], $ordered[$i]));
            $this->assertTrue(Semver::gt($ordered[$i + 1], $ordered[$i]));
        }
    }

    public function test_build_metadata_is_ignored(): void
    {
        $this->assertSame(0, Semver::compare('1.2.3+build.1', '1.2.3+other'));
        $this->assertTrue(Semver::gte('1.2.3', '1.2.3+x'));
    }

    #[DataProvider('invalidVersions')]
    public function test_invalid_versions_are_rejected(mixed $version): void
    {
        $this->assertFalse(Semver::isValid($version));
    }

    public static function invalidVersions(): array
    {
        return [['1.0'], ['v1.0.0'], ['1.0.0.0'], ['01.0.0'], ['1.0.0-'], ['../1.0.0'], [''], [null], [100], ["1.0.0\n"], ['1.0.0 ; rm']];
    }

    public function test_parse_throws_for_invalid_input(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Semver::parse('latest');
    }
}
