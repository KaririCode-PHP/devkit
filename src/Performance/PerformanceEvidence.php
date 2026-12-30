<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Performance;

use KaririCode\Devkit\Exception\InvalidPerformanceEvidenceException;

/**
 * The JSON evidence of a performance command (schema 1.0): the command, the revision it checked, the
 * outcome, the findings in canonical order and the command's metrics, sealed by the SHA-256 of the
 * rest of the document. `kcode perf:audit` also exports its findings as SARIF 2.1.0.
 *
 * @internal
 */
final readonly class PerformanceEvidence
{
    private const array COMMANDS = ['perf:audit', 'perf:cachegrind'];

    private const array STATUSES = ['passed' => 0, 'failed' => 1, 'incomplete' => 2];

    /**
     * @param string                   $revision The commit checked: 40 hexadecimal digits, zeros when unknown
     * @param list<PerformanceFinding> $findings Written in canonical order, without repeats
     * @param array<string, mixed>     $metrics
     */
    public function __construct(
        public string $command,
        public string $revision,
        public string $status,
        public array $findings,
        public array $metrics,
    ) {
        if (! \in_array($command, self::COMMANDS, true) || 1 !== preg_match('/\A[0-9a-f]{40}\z/', $revision) || ! isset(self::STATUSES[$status])) {
            throw InvalidPerformanceEvidenceException::invalidHeader();
        }
    }

    /** 0 passed, 1 failed, 2 incomplete. */
    public function exitCode(): int
    {
        return self::STATUSES[$this->status];
    }
}
