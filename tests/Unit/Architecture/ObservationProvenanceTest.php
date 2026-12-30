<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Architecture;

use KaririCode\Devkit\Architecture\ObservationProvenance;
use KaririCode\Devkit\Architecture\PinnedVerifier;
use KaririCode\Devkit\Security\ArtifactAttestation;
use KaririCode\Devkit\Security\ExpectedBuild;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(ObservationProvenance::class)]
#[CoversClass(PinnedVerifier::class)]
#[Group('fail-closed')]
final class ObservationProvenanceTest extends TestCase
{
    #[Test]
    public function missingVerifierCannotAuthenticateEvidence(): void
    {
        $digest = str_repeat('a', 64);

        self::assertFalse(new ObservationProvenance()->accepts(
            verifier: new PinnedVerifier('/nonexistent/kcode-gh', $digest),
            artifact: new ArtifactAttestation(path: '/nonexistent/observation.json', sha256: $digest, bundle: '{}'),
            expected: new ExpectedBuild(
                repository: 'owner/repo',
                revision: str_repeat('a', 40),
                ref: 'refs/heads/main',
                workflow: '.github/workflows/assessment.yml',
            ),
        ));
    }
}
