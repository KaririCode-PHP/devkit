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
    private const string PROVENANCE_SHA256 = 'f6fa3957e4452f017fe83f8c7355e975f0eb012172c1f0ba356da7c587bc1d49';

    public static function contains(string $root, SecurityFinding $finding): bool
    {
        $data = $finding->toArray();
        if ('generic-api-key' !== $data['rule'] || ! self::isRedis($root)) {
            return false;
        }
        $bytes = @file_get_contents(__DIR__ . '/../../resources/security/public-valkey-provenance.json', length: 65_537);
        if (false === $bytes || ! self::verifiedRecord($bytes)) {
            return false;
        }
        if (! ($record = json_decode($bytes, false, 16)) instanceof stdClass) {
            return false;
        }
        if (! \is_array($record->occurrences ?? null) || ! \is_string($record->revision ?? null) || ! \is_string($record->catalog_digest ?? null)) {
            return false;
        }

        return self::matchesRecord(root: $root, data: $data, occurrences: $record->occurrences, values: ['{revision}' => $record->revision, '{catalog_digest}' => $record->catalog_digest]);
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
            if (! $occurrence instanceof stdClass || $data['subject'] !== ($occurrence->path ?? null)) {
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
     * @param array<string, string> $values
     */
    private static function matchesOccurrence(string $root, array $data, stdClass $expected, array $values): bool
    {
        if (! \is_string($expected->path ?? null) || ! \is_string($expected->assignment ?? null) || ! \is_int($data['line']) || $data['line'] < 1) {
            return false;
        }
        $source = self::read($root . '/' . $expected->path, 8_388_608);
        if (null === $source || self::lineAt($source, $data['line']) !== strtr($expected->assignment, $values)) {
            return false;
        }

        return self::matchesColumns(line: $data['line'], observed: $data['occurrence'], columns: $expected->columns ?? null);
    }

    private static function matchesColumns(int $line, string|int|null $observed, mixed $columns): bool
    {
        return \is_array($columns) && \is_int($columns[0] ?? null) && \is_int($columns[1] ?? null)
            && $observed === \sprintf('%d:%d-%d:%d', $line, $columns[0], $line, $columns[1]);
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

    private static function isRedis(string $root): bool
    {
        $bytes = self::read($root . '/composer.json', 65_536);
        if (null === $bytes || ! ($package = json_decode($bytes, false, 16)) instanceof stdClass) {
            return false;
        }

        return 'kariricode/redis' === ($package->name ?? null);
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
