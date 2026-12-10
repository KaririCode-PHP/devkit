<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

/**
 * Typed reads from one decoded JSON object. A field that is missing or holds
 * another type reads as null, so the caller refuses it instead of guessing.
 */
final readonly class DocumentationJsonFields
{
    /** @param array<array-key, mixed> $fields */
    public function __construct(private array $fields)
    {
    }

    /** The fields of a decoded object or list; null for any other value. */
    public static function of(mixed $value): ?self
    {
        return \is_array($value) ? new self($value) : null;
    }

    public function value(string $key): mixed
    {
        return $this->fields[$key] ?? null;
    }

    public function string(string $key): ?string
    {
        $value = $this->value($key);

        return \is_string($value) ? $value : null;
    }

    public function int(string $key): ?int
    {
        $value = $this->value($key);

        return \is_int($value) ? $value : null;
    }

    /** @return array<array-key, mixed>|null */
    public function array(string $key): ?array
    {
        $value = $this->value($key);

        return \is_array($value) ? $value : null;
    }

    /** @return list<mixed>|null */
    public function list(string $key): ?array
    {
        $value = $this->value($key);

        return \is_array($value) && array_is_list($value) ? $value : null;
    }
}
