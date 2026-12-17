<?php

namespace App\Services\Seo\Schema;

use JsonSerializable;

/**
 * One typed schema.org node. Empty values (null, '', [], nodes without properties) are never serialised, so a property
 * appears in the markup only when there is real data behind it.
 */
final class JsonLdNode implements JsonSerializable
{
    /** @var array<string, mixed> */
    private array $properties = [];

    /**
     * @param  string|array<int, string>  $type
     */
    public function __construct(private string|array $type, private ?string $id = null) {}

    /**
     * @param  string|array<int, string>  $type
     */
    public static function make(string|array $type, ?string $id = null): self
    {
        return new self($type, $id);
    }

    /**
     * Reference to a node defined elsewhere in the graph: {"@id": "…"}.
     *
     * @return array{'@id': string}
     */
    public static function ref(string $id): array
    {
        return ['@id' => $id];
    }

    public function set(string $property, mixed $value): self
    {
        $value = self::clean($value);

        if ($value !== null) {
            $this->properties[$property] = $value;
        }

        return $this;
    }

    public function has(string $property): bool
    {
        return array_key_exists($property, $this->properties);
    }

    public function type(): string
    {
        return is_array($this->type) ? (string) ($this->type[0] ?? '') : $this->type;
    }

    public function isEmpty(): bool
    {
        return $this->properties === [];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return array_merge(
            ['@type' => $this->type],
            $this->id !== null && $this->id !== '' ? ['@id' => $this->id] : [],
            $this->properties,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    /**
     * Normalise a value: trims strings, converts nested nodes, drops everything empty. Returns null for "nothing".
     */
    private static function clean(mixed $value): mixed
    {
        if ($value instanceof self) {
            return $value->isEmpty() ? null : $value->toArray();
        }

        if (is_string($value)) {
            $value = trim($value);

            return $value === '' ? null : $value;
        }

        if (is_array($value)) {
            $isList = array_is_list($value);
            $out = [];

            foreach ($value as $key => $item) {
                $item = self::clean($item);

                if ($item !== null) {
                    $out[$key] = $item;
                }
            }

            if ($out === [] || ($isList === false && array_keys($out) === ['@type'])) {
                return null;
            }

            return $isList ? array_values($out) : $out;
        }

        return $value;
    }
}
