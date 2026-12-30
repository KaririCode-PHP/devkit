<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Performance;

use KaririCode\Devkit\Core\Decoded;
use KaririCode\Devkit\Exception\IncompletePerformanceScanException;

/**
 * Decodes the report of the performance scanner. A report without its scope, counts or parse errors is refused: the
 * audit would clear source that nothing proves was read.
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
            scope: Decoded::stringList($input['scope'] ?? null) ?? throw IncompletePerformanceScanException::invalidReport($exitCode),
            filesScanned: Decoded::int($input['files_scanned'] ?? null) ?? throw IncompletePerformanceScanException::invalidReport($exitCode),
            parseErrors: Decoded::stringList($input['parse_errors'] ?? null) ?? throw IncompletePerformanceScanException::invalidReport($exitCode),
            durationMs: Decoded::int($input['duration_ms'] ?? null) ?? throw IncompletePerformanceScanException::invalidReport($exitCode),
            findings: array_map(PerformanceFindingReader::read(...), Decoded::arrays($input['findings'] ?? null)),
        );
    }
}
