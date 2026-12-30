<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Architecture;

/**
 * The run in which a verifier made an observation.
 *
 * @internal
 */
final readonly class ObservationExecution
{
    /** @param string|null $seed Of a randomized verifier, when it reports one */
    public function __construct(
        public string $runId,
        public VerifierOutcome $outcome,
        public string $environmentSha256,
        public ?string $seed = null,
    ) {}
}
