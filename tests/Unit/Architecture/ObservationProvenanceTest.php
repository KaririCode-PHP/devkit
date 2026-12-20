<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Architecture;

use KaririCode\Devkit\Architecture\ObservationProvenance;
use KaririCode\Devkit\Security\ArtifactAttestation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ObservationProvenance::class)]
final class ObservationProvenanceTest extends TestCase
{
    public function testMissingVerifierCannotAuthenticateEvidence(): void
    {
        $digest = str_repeat('a', 64);
        $expected = [
            'repository' => 'owner/repo',
            'revision' => str_repeat('a', 40),
            'ref' => 'refs/heads/main',
            'workflow' => '.github/workflows/assessment.yml',
        ];

        self::assertFalse(new ObservationProvenance()->accepts(
            '/nonexistent/kcode-gh',
            $digest,
            new ArtifactAttestation('/nonexistent/observation.json', $digest, '{}'),
            $expected,
        ));
    }
}
