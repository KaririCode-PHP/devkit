<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Performance;

use KaririCode\Devkit\Core\Decoded;
use KaririCode\Devkit\Exception\IncompletePerformanceScanException;

/**
 * Decodes the report of the performance scanner. A report without its scope, its counts or the files
 * it did not judge is refused: the audit would clear source that nothing proves was read.
 *
 * @internal
 */
final class AuditScanReader
{
    /**
     * @param array<array-key, mixed> $input
     * @param int                     $exitCode The exit status of the scanner, for the refusal
     */
    public static function read(array $input, int $exitCode): AuditScan
    {
        return new AuditScan(
            scope: self::files($input['scope'] ?? null, $exitCode),
            filesScanned: self::count($input['files_scanned'] ?? null, $exitCode),
            parseErrors: self::files($input['parse_errors'] ?? null, $exitCode),
            unreadable: self::files($input['unreadable'] ?? null, $exitCode),
            durationMs: self::count($input['duration_ms'] ?? null, $exitCode),
            findings: array_map(PerformanceFindingReader::read(...), Decoded::arrays($input['findings'] ?? null)),
        );
    }

    /** @return list<string> */
    private static function files(mixed $value, int $exitCode): array
    {
        return Decoded::stringList($value) ?? throw IncompletePerformanceScanException::invalidReport($exitCode);
    }

    private static function count(mixed $value, int $exitCode): int
    {
        return Decoded::int($value) ?? throw IncompletePerformanceScanException::invalidReport($exitCode);
    }
}
