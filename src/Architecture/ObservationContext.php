<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Architecture;

/**
 * Says what an observation is about. The trusted caller states the context it expects; an observation repeats the one
 * it was made in.
 *
 * @internal
 */
final readonly class ObservationContext
{
    /** @param non-empty-string $requirementId */
    public function __construct(
        public string $requirementId,
        public ObservationSubject $subject,
        public ObservationVerifier $verifier,
        public ObservationExecution $execution,
    ) {}
}
