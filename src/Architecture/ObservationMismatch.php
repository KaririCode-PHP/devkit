<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Architecture;

/**
 * Names what keeps an observation from counting in an assessment: a part of its context that is not the expected one, or
 * an artifact that is not the one it names.
 *
 * @internal
 */
enum ObservationMismatch: string
{
    case Requirement = 'context-mismatch:requirementId';
    case Subject = 'context-mismatch:subject';
    case Verifier = 'context-mismatch:verifier';
    case Execution = 'context-mismatch:execution';
    case DuplicateArtifact = 'duplicate-artifact';
    case ArtifactBytes = 'artifact-mismatch';
    case UnexpectedArtifact = 'unexpected-artifact';
}
