<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

/**
 * Names the files that the controls leave in the evidence directory of `kcode assure`.
 *
 * @internal
 */
enum ReportFile: string
{
    case SecurityEvidence = 'security-evidence.json';
    case SecuritySarif = 'security.sarif';
    case PerformanceEvidence = 'performance-evidence.json';
    case PerformanceSarif = 'performance.sarif';
    case Architecture = 'architecture.json';
    case Knowledge = 'knowledge.json';

    /** A report over this size is not recorded, because a consumer could not check it. */
    public const int MAX_BYTES = 67_108_864;

    /** The option of the command that names the file; null when the file holds what the command prints. */
    public function option(): ?string
    {
        return match ($this) {
            self::SecurityEvidence => '--json',
            self::SecuritySarif, self::PerformanceSarif => '--sarif',
            self::PerformanceEvidence, self::Architecture, self::Knowledge => null,
        };
    }
}
