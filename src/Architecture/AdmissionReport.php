<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Architecture;

/**
 * What the orchestrator of an assessment gets back: the exit status to end with and the JSON report to publish.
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
