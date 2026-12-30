<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Performance;

/**
 * Holds what the performance scanner reported about one run: the paths it read and what it found in them.
 *
 * @internal
 */
final readonly class AuditScan
{
    /**
     * @param list<string>             $scope       The scanned paths relative to the project root; '' for the root itself
     * @param list<string>             $parseErrors The files that do not parse, which the scanner did not judge
     * @param list<PerformanceFinding> $findings
     */
    public function __construct(
        public array $scope,
        public int $filesScanned,
        public array $parseErrors,
        public int $durationMs,
        public array $findings,
    ) {}
}
