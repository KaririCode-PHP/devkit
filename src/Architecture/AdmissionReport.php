<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Architecture;

/**
 * Gives the orchestrator of an assessment the exit status to end with and the JSON report to publish.
 *
 * @internal
 */
final readonly class AdmissionReport
{
    public function __construct(
        public int $exitCode,
        public string $json,
    ) {}
}
