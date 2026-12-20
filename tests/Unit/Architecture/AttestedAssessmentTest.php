<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Architecture;

use KaririCode\Devkit\Architecture\AttestedAssessment;
use KaririCode\Devkit\Security\ArtifactAttestation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(AttestedAssessment::class)]
final class AttestedAssessmentTest extends TestCase
{
    public function testMissingArtifactIsInconclusive(): void
    {
        $digest = str_repeat('a', 64);
        $entry = [
            'attestation' => new ArtifactAttestation('/nonexistent/observation.json', $digest, '{}'),
            'signer' => ['repository' => 'owner/repo', 'revision' => str_repeat('a', 40), 'ref' => 'refs/heads/main', 'workflow' => '.github/workflows/assessment.yml'],
            'expected' => [],
            'artifacts' => [],
        ];
        $result = new AttestedAssessment()->evaluate(['I1' => true, 'I2' => true], [$entry, $entry], '/nonexistent/kcode-gh', $digest);
        self::assertSame(['verdict' => 'inconclusive', 'rejected' => [], 'incomplete' => ['I1', 'I2'], 'invalidEvidence' => 2], $result);
    }
}
