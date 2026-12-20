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
        $result = new AttestedAssessment()->evaluate(
            ['I1' => true],
            '/nonexistent/kcode-gh',
            $digest,
            new ArtifactAttestation('/nonexistent/observation.json', $digest, '{}'),
            ['repository' => 'owner/repo', 'revision' => str_repeat('a', 40), 'ref' => 'refs/heads/main', 'workflow' => '.github/workflows/assessment.yml'],
            [],
            [],
        );
        self::assertSame(['verdict' => 'inconclusive', 'rejected' => [], 'incomplete' => ['I1'], 'invalidEvidence' => 1], $result);
    }
}
