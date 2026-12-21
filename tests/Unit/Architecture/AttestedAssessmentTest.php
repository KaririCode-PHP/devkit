<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Architecture;

use KaririCode\Devkit\Architecture\AttestedAssessment;
use KaririCode\Devkit\Security\ArtifactAttestation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(AttestedAssessment::class)]
#[Group('fail-closed')]
final class AttestedAssessmentTest extends TestCase
{
    #[Test]
    public function missingArtifactIsInconclusive(): void
    {
        $digest = str_repeat('a', 64);
        $entry = [
            'attestation' => new ArtifactAttestation(path: '/nonexistent/observation.json', sha256: $digest, bundle: '{}'),
            'signer' => ['repository' => 'owner/repo', 'revision' => str_repeat('a', 40), 'ref' => 'refs/heads/main', 'workflow' => '.github/workflows/assessment.yml'],
            'expected' => [],
            'artifacts' => [],
        ];
        $result = new AttestedAssessment()->evaluate(required: ['I1' => true, 'I2' => true], entries: [$entry, $entry], tool: '/nonexistent/kcode-gh', toolDigest: $digest);
        self::assertSame(['verdict' => 'inconclusive', 'rejected' => [], 'incomplete' => ['I1', 'I2'], 'invalidEvidence' => 2], $result);
    }
}
