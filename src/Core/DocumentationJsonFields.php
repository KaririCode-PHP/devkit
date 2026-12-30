<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

/**
 * Typed reads from one decoded JSON object. A field that is missing or holds
 * another type reads as null, so the caller refuses it instead of guessing.
 *
 * @internal
 */
final readonly class DocumentationJsonFields
{
    /** @param array<array-key, mixed> $fields */
    public function __construct(private array $fields) {}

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
        return Decoded::string($this->value($key));
    }

    public function int(string $key): ?int
    {
        return Decoded::int($this->value($key));
    }

    /** @return array<array-key, mixed>|null */
    public function array(string $key): ?array
    {
        return Decoded::array($this->value($key));
    }

    /** @return list<mixed>|null */
    public function list(string $key): ?array
    {
        $value = Decoded::array($this->value($key));

        return null !== $value && array_is_list($value) ? $value : null;
    }
}
