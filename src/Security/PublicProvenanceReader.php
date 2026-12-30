<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use KaririCode\Devkit\Core\Decoded;

/**
 * Decodes the provenance record DevKit ships, once it is the exact file its digest names.
 *
 * @internal
 */
final class PublicProvenanceReader
{
    /** Immutable DevKit resource digest, never a project-controlled value. */
    private const string SHA256 = '20635f8f908ca4255c84c16c116abfd74b9eb84dde377adb763d28a2e53ad4aa';

    private const string FILE = __DIR__ . '/../../resources/security/public-valkey-provenance.json';

    /** The deepest nesting that is decoded. */
    private const int MAX_DEPTH = 16;

    /** The record; null when the file is not the one this class was written for. */
    public static function read(string $file = self::FILE): ?PublicProvenanceRecord
    {
        $bytes = @file_get_contents($file, length: 65_537);
        if (false === $bytes || ! hash_equals(self::SHA256, hash('sha256', $bytes))) {
            return null;
        }
        $record = Decoded::array(json_decode($bytes, true, self::MAX_DEPTH)) ?? [];
        $values = ['{revision}' => self::text($record, 'revision'), '{catalog_digest}' => self::text($record, 'catalog_digest')];

        return new PublicProvenanceRecord(
            self::text($record, 'project_manifest_sha256'),
            array_map(static fn(array $occurrence): PublicOccurrence => self::occurrence($occurrence, $values), Decoded::arrays($record['occurrences'] ?? null)),
        );
    }

    /**
     * @param array<array-key, mixed> $occurrence
     * @param array<string, string> $values The published values, by the placeholder that stands for each
     */
    private static function occurrence(array $occurrence, array $values): PublicOccurrence
    {
        $line = Decoded::int($occurrence['line'] ?? null) ?? 0;
        $columns = Decoded::array($occurrence['columns'] ?? null);

        return new PublicOccurrence(
            path: self::text($occurrence, 'path'),
            line: $line,
            position: new SourceSpan($line, Decoded::int($columns[0] ?? null) ?? 0, $line, Decoded::int($columns[1] ?? null) ?? 0)->text(),
            text: strtr(self::text($occurrence, 'assignment'), $values),
            sourceSha256: self::text($occurrence, 'source_sha256'),
        );
    }

    /** @param array<array-key, mixed> $fields */
    private static function text(array $fields, string $name): string
    {
        return Decoded::string($fields[$name] ?? null) ?? '';
    }
}
