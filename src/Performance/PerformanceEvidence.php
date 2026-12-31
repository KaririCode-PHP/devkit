<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Performance;

use KaririCode\Devkit\ValueObject\GitRevision;

/**
 * Ties what a performance command found to the revision it checked, so that the command can publish both.
 *
 * @internal
 */
final readonly class PerformanceEvidence
{
    /** @param GitRevision|null $revision The commit checked; null when git cannot tell it */
    public function __construct(
        public ?GitRevision $revision,
        public AuditOutcome|InstructionOutcome $outcome,
    ) {}
}
