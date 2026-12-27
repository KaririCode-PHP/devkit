<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use stdClass;

/**
 * Classifies three exact, independently verified public Valkey provenance
 * values after the scanner report has been validated (ADR-041).
 * No project-supplied ignore, general digest pattern or other rule applies.
 *
 * @internal
 */
final readonly class PublicValkeyProvenance
{
    /** Immutable DevKit resource digest, never a project-controlled value. */
    private const string PROVENANCE_SHA256 = '20635f8f908ca4255c84c16c116abfd74b9eb84dde377adb763d28a2e53ad4aa';

    public static function contains(string $root, SecurityFinding $finding): bool
    {
        $data = $finding->toArray();
        if ('generic-api-key' !== $data['rule']) {
            return false;
        }
        $record = self::record();
        if (null === $record || ! self::isRedis($root, $record['manifest'])) {
            return false;
        }

        return self::matchesRecord(root: $root, data: $data, occurrences: $record['occurrences'], values: ['{revision}' => $record['revision'], '{catalog_digest}' => $record['catalog_digest']]);
    }

    /** @return array{occurrences: array<mixed>, revision: string, catalog_digest: string, manifest: string}|null */
    private static function record(): ?array
    {
        $bytes = @file_get_contents(__DIR__ . '/../../resources/security/public-valkey-provenance.json', length: 65_537);
        if (false === $bytes || ! self::verifiedRecord($bytes) || ! \is_array($record = json_decode($bytes, true, 16))) {
            return null;
        }

        return self::metadata($record);
    }

    /**
     * @param array<mixed> $record
     * @return array{occurrences: array<mixed>, revision: string, catalog_digest: string, manifest: string}|null
     */
    private static function metadata(array $record): ?array
    {
        if (! \is_array($occurrences = $record['occurrences'] ?? null) || ! \is_string($revision = $record['revision'] ?? null) || ! \is_string($digest = $record['catalog_digest'] ?? null) || ! \is_string($manifest = $record['project_manifest_sha256'] ?? null)) {
            return null;
        }

        return ['occurrences' => $occurrences, 'revision' => $revision, 'catalog_digest' => $digest, 'manifest' => $manifest];
    }

    private static function verifiedRecord(string|false $bytes): bool
    {
        return false !== $bytes && hash_equals(self::PROVENANCE_SHA256, hash('sha256', $bytes));
    }

    /**
     * @param array<string, string|int|null> $data
     * @param array<mixed> $occurrences
     * @param array<string, string> $values
     */
    private static function matchesRecord(string $root, array $data, array $occurrences, array $values): bool
    {
        foreach ($occurrences as $occurrence) {
            if (! \is_array($occurrence) || $data['subject'] !== ($occurrence['path'] ?? null) || $data['line'] !== ($occurrence['line'] ?? null)) {
                continue;
            }
            if (self::matchesOccurrence(root: $root, data: $data, expected: $occurrence, values: $values)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<string, string|int|null> $data
     * @param array<mixed> $expected
     * @param array<string, string> $values
     */
    private static function matchesOccurrence(string $root, array $data, array $expected, array $values): bool
    {
        $expectation = self::sourceExpectation($expected);
        if (null === $expectation || ! \is_int($data['line']) || $data['line'] < 1) {
            return false;
        }
        $source = self::read($root . '/' . $expectation['path'], 8_388_608);
        if (null === $source || ! self::hasDigest($source, $expectation['digest']) || self::lineAt($source, $data['line']) !== strtr($expectation['assignment'], $values)) {
            return false;
        }

        return self::matchesColumns(line: $data['line'], observed: $data['occurrence'], columns: $expected['columns'] ?? null);
    }

    /**
     * @param array<mixed> $expected
     * @return array{path: string, assignment: string, digest: string}|null
     */
    private static function sourceExpectation(array $expected): ?array
    {
        if (! \is_string($path = $expected['path'] ?? null) || ! \is_string($assignment = $expected['assignment'] ?? null) || ! \is_string($digest = $expected['source_sha256'] ?? null)) {
            return null;
        }

        return ['path' => $path, 'assignment' => $assignment, 'digest' => $digest];
    }

    private static function matchesColumns(int $line, string|int|null $observed, mixed $columns): bool
    {
        if (! \is_array($columns)) {
            return false;
        }
        $start = self::integer($columns[0] ?? null);
        $end = self::integer($columns[1] ?? null);

        return null !== $start && null !== $end && $observed === \sprintf('%d:%d-%d:%d', $line, $start, $line, $end);
    }

    private static function integer(mixed $value): ?int
    {
        return \is_int($value) ? $value : null;
    }

    private static function lineAt(string $source, int $number): ?string
    {
        $start = 0;
        for ($line = 1; $line < $number; ++$line) {
            $next = strpos($source, "\n", $start);
            if (false === $next) {
                return null;
            }
            $start = $next + 1;
        }

        $end = strpos($source, "\n", $start);

        return false === $end ? substr($source, $start) : substr($source, $start, $end - $start);
    }

    private static function isRedis(string $root, string $digest): bool
    {
        $bytes = self::read($root . '/composer.json', 65_536);
        if (! self::hasDigest($bytes, $digest) || null === $bytes || ! ($package = json_decode($bytes, false, 16)) instanceof stdClass) {
            return false;
        }

        return 'kariricode/redis' === ($package->name ?? null);
    }

    private static function hasDigest(?string $bytes, string $digest): bool
    {
        return null !== $bytes && hash_equals($digest, hash('sha256', $bytes));
    }

    /** @param int<1, 8388608> $maximum */
    private static function read(string $path, int $maximum): ?string
    {
        if (! is_file($path) || is_link($path) || realpath($path) !== $path) {
            return null;
        }

        $bytes = @file_get_contents($path, length: $maximum + 1);

        return false !== $bytes && \strlen($bytes) <= $maximum ? $bytes : null;
    }
}
