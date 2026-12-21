<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Architecture;

use KaririCode\Devkit\Architecture\ObservationProvenance;
use KaririCode\Devkit\Security\ArtifactAttestation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(ObservationProvenance::class)]
#[Group('fail-closed')]
final class ObservationProvenanceTest extends TestCase
{
    #[Test]
    public function missingVerifierCannotAuthenticateEvidence(): void
    {
        $digest = str_repeat('a', 64);
        $expected = [
            'repository' => 'owner/repo',
            'revision' => str_repeat('a', 40),
            'ref' => 'refs/heads/main',
            'workflow' => '.github/workflows/assessment.yml',
        ];

        self::assertFalse(new ObservationProvenance()->accepts(
            tool: '/nonexistent/kcode-gh',
            toolDigest: $digest,
            artifact: new ArtifactAttestation(path: '/nonexistent/observation.json', sha256: $digest, bundle: '{}'),
            expected: $expected,
        ));
    }
}
