<?php

namespace App\Platform\Support;

use InvalidArgumentException;

/**
 * Minimal Semantic Versioning 2.0.0 parser / comparator (no dependencies).
 */
final class Semver
{
    private const PATTERN = '/^(0|[1-9]\d*)\.(0|[1-9]\d*)\.(0|[1-9]\d*)(?:-((?:0|[1-9]\d*|\d*[a-zA-Z-][0-9a-zA-Z-]*)(?:\.(?:0|[1-9]\d*|\d*[a-zA-Z-][0-9a-zA-Z-]*))*))?(?:\+([0-9a-zA-Z-]+(?:\.[0-9a-zA-Z-]+)*))?$/D';

    public static function isValid(mixed $version): bool
    {
        return is_string($version) && strlen($version) <= 64 && preg_match(self::PATTERN, $version) === 1;
    }

    /**
     * @return array{0: int, 1: int, 2: int, 3: list<string>}
     */
    public static function parse(string $version): array
    {
        if (! self::isValid($version)) {
            throw new InvalidArgumentException("Versiune invalidă (semver): [{$version}]");
        }

        preg_match(self::PATTERN, $version, $m);

        return [(int) $m[1], (int) $m[2], (int) $m[3], ($m[4] ?? '') === '' ? [] : explode('.', $m[4])];
    }

    /**
     * -1 when $a < $b, 0 when equal precedence, 1 when $a > $b (build metadata ignored).
     */
    public static function compare(string $a, string $b): int
    {
        $pa = self::parse($a);
        $pb = self::parse($b);

        for ($i = 0; $i < 3; $i++) {
            if ($pa[$i] !== $pb[$i]) {
                return $pa[$i] <=> $pb[$i];
            }
        }

        [$ra, $rb] = [$pa[3], $pb[3]];

        // A version without pre-release identifiers has higher precedence.
        if ($ra === [] || $rb === []) {
            return ($ra === [] ? 1 : 0) <=> ($rb === [] ? 1 : 0);
        }

        foreach ($ra as $i => $idA) {
            if (! array_key_exists($i, $rb)) {
                return 1;
            }

            $idB = $rb[$i];
            $numA = ctype_digit($idA);
            $numB = ctype_digit($idB);

            if ($numA && $numB) {
                $cmp = (int) $idA <=> (int) $idB;
            } elseif ($numA !== $numB) {
                $cmp = $numA ? -1 : 1; // numeric identifiers have lower precedence
            } else {
                $cmp = strcmp($idA, $idB) <=> 0;
            }

            if ($cmp !== 0) {
                return $cmp;
            }
        }

        return count($ra) <=> count($rb);
    }

    public static function gt(string $a, string $b): bool
    {
        return self::compare($a, $b) > 0;
    }

    public static function gte(string $a, string $b): bool
    {
        return self::compare($a, $b) >= 0;
    }
}
