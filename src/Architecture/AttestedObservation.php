<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Architecture;

use KaririCode\Devkit\Security\ArtifactAttestation;
use KaririCode\Devkit\Security\ExpectedBuild;

/**
 * One observation handed over for assessment, with everything it is held to: the build that has to have signed it, the
 * context it has to be about and the bytes of the artifacts it names.
 *
 * @internal
 */
final readonly class AttestedObservation
{
    /** @param array<string, string> $artifacts Bytes by name */
    public function __construct(
        public ArtifactAttestation $attestation,
        public ExpectedBuild $signer,
        public ObservationContext $expected,
        public array $artifacts,
    ) {}
}
