<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Architecture;

/**
 * Says how the execution of a verifier ended, and what such an execution can support.
 *
 * @internal
 */
enum VerifierOutcome: string
{
    case Completed = 'completed';
    case Timeout = 'timeout';
    case Error = 'error';
    case Unsupported = 'unsupported';

    /** Whether an execution that ended so can support the state. One that did not complete says nothing either way. */
    public function supports(ObservationState $state, bool $withArtifacts): bool
    {
        return match ($this) {
            self::Completed => match ($state) {
                ObservationState::Observed, ObservationState::Disproven => $withArtifacts,
                ObservationState::Unknown => true,
                ObservationState::Unsupported => false,
            },
            self::Timeout, self::Error => ObservationState::Unknown === $state,
            self::Unsupported => ObservationState::Unsupported === $state,
        };
    }
}
