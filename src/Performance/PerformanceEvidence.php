<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Performance;

use KaririCode\Devkit\Core\DigestFormat;
use KaririCode\Devkit\Exception\InvalidPerformanceEvidenceException;

/**
 * The evidence of a performance command: the revision it checked and what it found there.
 *
 * @internal
 */
final readonly class PerformanceEvidence
{
    /** @param string $revision The commit checked: 40 hexadecimal digits, zeros when unknown */
    public function __construct(
        public string $revision,
        public AuditOutcome|InstructionOutcome $outcome,
    ) {
        if (1 !== preg_match(DigestFormat::SHA1_REVISION, $revision)) {
            throw InvalidPerformanceEvidenceException::invalidHeader();
        }
    }
}
