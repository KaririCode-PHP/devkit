<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

/**
 * Holds how one control of a run ended and the reports it left. It never holds what the command printed.
 *
 * @internal
 */
final readonly class ControlResult
{
    /**
     * @param int|null             $exitCode Of the command; null when it was not started
     * @param list<RecordedReport> $evidence
     */
    public function __construct(
        public AssuranceControl $control,
        public ControlReason $reason,
        public ?int $exitCode,
        public int $durationMs,
        public array $evidence = [],
    ) {}
}
