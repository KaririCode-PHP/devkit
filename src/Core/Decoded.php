<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use stdClass;

/**
 * Reads a value decoded from JSON or loaded from PHP as the type its caller expects. A value of another type reads as
 * null, or as nothing in a list, so the caller refuses it instead of trusting it.
 *
 * @internal
 */
final class Decoded
{
    public static function string(mixed $value): ?string
    {
        return \is_string($value) ? $value : null;
    }

    public static function bool(mixed $value): ?bool
    {
        return \is_bool($value) ? $value : null;
    }

    public static function int(mixed $value): ?int
    {
        return \is_int($value) ? $value : null;
    }

    /** A JSON object decoded as an object. */
    public static function object(mixed $value): ?stdClass
    {
        return $value instanceof stdClass ? $value : null;
    }

    /** @return array<array-key, mixed>|null */
    public static function array(mixed $value): ?array
    {
        return \is_array($value) ? $value : null;
    }

    /**
     * The entries of an array that are arrays themselves, in their order; none when the value is no array.
     *
     * @return list<array<array-key, mixed>>
     */
    public static function arrays(mixed $value): array
    {
        $value = \is_array($value) ? $value : [];
        $arrays = [];
        foreach (array_keys($value) as $key) {
            if (\is_array($value[$key])) {
                $arrays[] = $value[$key];
            }
        }

        return $arrays;
    }

    /**
     * The entries of an array that are strings, in their order; none when the value is no array.
     *
     * @return list<string>
     */
    public static function strings(mixed $value): array
    {
        $value = \is_array($value) ? $value : [];
        $strings = [];
        foreach (array_keys($value) as $key) {
            if (\is_string($value[$key])) {
                $strings[] = $value[$key];
            }
        }

        return $strings;
    }

    /**
     * The value when it is an array whose keys are all strings, an empty array included.
     *
     * @return array<string, mixed>|null
     */
    public static function map(mixed $value): ?array
    {
        if (! \is_array($value)) {
            return null;
        }
        $keys = self::strings(array_keys($value));

        return \count($keys) === \count($value) ? array_combine($keys, array_values($value)) : null;
    }

    /**
     * The value when it is a list of strings only, an empty list included.
     *
     * @return list<string>|null
     */
    public static function stringList(mixed $value): ?array
    {
        if (! \is_array($value) || ! array_is_list($value)) {
            return null;
        }
        $strings = self::strings($value);

        return \count($strings) === \count($value) ? $strings : null;
    }

    /**
     * The value when it is an array of strings only, by string keys, an empty array included.
     *
     * @return array<string, string>|null
     */
    public static function stringMap(mixed $value): ?array
    {
        $map = self::map($value);
        if (null === $map) {
            return null;
        }
        $strings = [];
        foreach (array_keys($map) as $key) {
            if (! \is_string($map[$key])) {
                return null;
            }
            $strings[$key] = $map[$key];
        }

        return $strings;
    }
}
