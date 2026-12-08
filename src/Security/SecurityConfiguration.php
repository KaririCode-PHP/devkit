<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use InvalidArgumentException;
use JsonException;
use stdClass;

/** Owner-supplied declarative configuration; no checkout discovery or merging. */
final readonly class SecurityConfiguration
{
    /**
     * @param list<string> $required
     * @param array<string, array{version: string, path: string, sha256: string, timeout_ms: int, output_bytes: int}> $providers
     */
    private function __construct(
        public array $required,
        public array $providers,
    ) {
    }

    public static function fromJson(string $json): self
    {
        if (\strlen($json) > 65_536) {
            throw new InvalidArgumentException('Security configuration exceeds size limit.');
        }

        try {
            $root = json_decode($json, false, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new InvalidArgumentException('Invalid security configuration JSON.');
        }

        self::rejectDuplicateKeys($json);
        if (! $root instanceof stdClass || ! self::hasKeys($root, ['schema_version', 'required', 'providers']) || '1.0' !== $root->schema_version) {
            throw new InvalidArgumentException('Invalid security configuration envelope.');
        }
        if (! \is_array($root->required) || [] === $root->required || ! \is_array($root->providers) || \count($root->providers) > 64) {
            throw new InvalidArgumentException('Invalid provider or required-control list.');
        }

        $providers = [];
        foreach ($root->providers as $entry) {
            [$id, $provider] = self::parseProvider($entry);
            if (isset($providers[$id])) {
                throw new InvalidArgumentException('Duplicate provider identifier.');
            }
            $providers[$id] = $provider;
        }

        $required = [];
        foreach ($root->required as $id) {
            if (! \is_string($id) || ! isset($providers[$id]) || \in_array($id, $required, true)) {
                throw new InvalidArgumentException('Unknown or duplicate required provider.');
            }
            $required[] = $id;
        }

        sort($required, SORT_STRING);
        ksort($providers, SORT_STRING);

        return new self($required, $providers);
    }

    /**
     * @return array{string, array{version: string, path: string, sha256: string, timeout_ms: int, output_bytes: int}}
     */
    private static function parseProvider(mixed $entry): array
    {
        if (! $entry instanceof stdClass || ! self::hasKeys($entry, ['id', 'version', 'path', 'sha256', 'timeout_ms', 'output_bytes'])) {
            throw new InvalidArgumentException('Invalid provider fields.');
        }
        if (! \is_string($entry->id) || 1 !== preg_match('/\A[a-z][a-z0-9-]{0,63}\z/', $entry->id)
            || ! \is_string($entry->version) || 1 !== preg_match('/\A[A-Za-z0-9][A-Za-z0-9.+_-]{0,63}\z/', $entry->version)
            || ! \is_string($entry->path) || \strlen($entry->path) > 4096 || 1 !== preg_match('~\A/(?:[^/\x00-\x1f\x7f]+/)*[^/\x00-\x1f\x7f]+\z~', $entry->path)
            || \in_array('.', explode('/', $entry->path), true) || \in_array('..', explode('/', $entry->path), true)
            || ! \is_string($entry->sha256) || 1 !== preg_match('/\A[0-9a-f]{64}\z/', $entry->sha256)
            || ! \is_int($entry->timeout_ms) || $entry->timeout_ms < 1 || $entry->timeout_ms > 300_000
            || ! \is_int($entry->output_bytes) || $entry->output_bytes < 1 || $entry->output_bytes > 16_777_216) {
            throw new InvalidArgumentException('Invalid provider configuration.');
        }

        return [$entry->id, [
            'version' => $entry->version,
            'path' => $entry->path,
            'sha256' => $entry->sha256,
            'timeout_ms' => $entry->timeout_ms,
            'output_bytes' => $entry->output_bytes,
        ]];
    }

    /** @param list<string> $expected */
    private static function hasKeys(stdClass $object, array $expected): bool
    {
        $keys = array_keys(get_object_vars($object));
        sort($keys, SORT_STRING);
        sort($expected, SORT_STRING);

        return $keys === $expected;
    }

    /** JSON syntax has already been validated; reject duplicate decoded object names. */
    private static function rejectDuplicateKeys(string $json): void
    {
        $stack = [];
        $length = \strlen($json);
        for ($i = 0; $i < $length; ++$i) {
            $char = $json[$i];
            if ('{' === $char || '[' === $char) {
                $stack[] = [];
            } elseif ('}' === $char || ']' === $char) {
                array_pop($stack);
            } elseif ('"' === $char) {
                $start = $i++;
                while ('"' !== $json[$i]) {
                    if ('\\' === $json[$i]) {
                        ++$i;
                    }
                    ++$i;
                }
                $next = $i + 1 + strspn($json, " \t\r\n", $i + 1);
                if (':' === ($json[$next] ?? '')) {
                    $decoded = json_decode(substr($json, $start, $i - $start + 1), false, 16, JSON_THROW_ON_ERROR);
                    if (! \is_string($decoded)) {
                        throw new InvalidArgumentException('Invalid security configuration property.');
                    }
                    $key = ':' . $decoded;
                    $index = \count($stack) - 1;
                    if (isset($stack[$index][$key])) {
                        throw new InvalidArgumentException('Duplicate security configuration property.');
                    }
                    $stack[$index][$key] = true;
                }
            }
        }
    }
}
