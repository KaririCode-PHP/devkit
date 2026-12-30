<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Architecture;

use KaririCode\Devkit\ValueObject\Sha256;

/**
 * Identifies the run in which a verifier made an observation, and says how that run ended.
 *
 * @internal
 */
final readonly class ObservationExecution
{
    /**
     * @param non-empty-string $runId
     * @param string|null      $seed  Of a randomized verifier, when it reports one
     */
    public function __construct(
        public string $runId,
        public VerifierOutcome $outcome,
        public Sha256 $environmentSha256,
        public ?string $seed = null,
    ) {}

    public function equals(self $other): bool
    {
        return $this->runId === $other->runId
            && $this->outcome === $other->outcome
            && $this->environmentSha256->equals($other->environmentSha256)
            && $this->seed === $other->seed;
    }
}
