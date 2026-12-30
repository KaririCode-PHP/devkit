<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Configuration;

use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;
use const PHP_EOL;

/**
 * Writes the generated Compose file as YAML, so that kcode needs no YAML library.
 *
 * Supports exactly what `.kcode/docker/compose.yaml` needs: nested maps,
 * lists and scalars. Strings are emitted as JSON strings, which are valid
 * YAML double-quoted scalars, so no value can be misread as a number,
 * boolean or anchor.
 *
 * @internal
 *
 * @since 1.2.0
 */
final class YamlWriter
{
    private const string INDENT = '  ';
    private const string PLAIN_KEY = '/^[A-Za-z0-9_.\/-]+$/';

    /** @param array<array-key, mixed> $data */
    public function dump(array $data): string
    {
        return $this->block($data, 0);
    }

    /** @param array<array-key, mixed> $data */
    private function block(array $data, int $depth): string
    {
        $padding = str_repeat(self::INDENT, $depth);
        $yaml = '';

        $list = array_is_list($data);

        foreach (array_keys($data) as $key) {
            $yaml .= $this->entry($list ? $padding . '-' : $padding . $this->key((string) $key) . ':', $data[$key], $depth);
        }

        return $yaml;
    }

    /** One entry of a block: a nested block under its prefix, or a scalar after it. */
    private function entry(string $prefix, mixed $value, int $depth): string
    {
        return \is_array($value) && [] !== $value
            ? $prefix . PHP_EOL . $this->block($value, $depth + 1)
            : $prefix . ' ' . $this->scalar($value) . PHP_EOL;
    }

    private function key(string $key): string
    {
        return 1 === preg_match(self::PLAIN_KEY, $key) ? $key : $this->quote($key);
    }

    private function scalar(mixed $value): string
    {
        return match (true) {
            null === $value => 'null',
            true === $value => 'true',
            false === $value => 'false',
            \is_int($value), \is_float($value) => (string) $value,
            \is_array($value) => '[]',
            \is_string($value) => $this->quote($value),
            default => $this->quote(get_debug_type($value)),
        };
    }

    private function quote(string $value): string
    {
        return json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }
}
