<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Architecture;

use KaririCode\Devkit\Architecture\ExecutableAdmissionGate;
use KaririCode\Devkit\Security\ArtifactAttestation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ExecutableAdmissionGate::class)]
final class ExecutableAdmissionGateTest extends TestCase
{
    public function testEmptyPolicyCannotPass(): void
    {
        $result = new ExecutableAdmissionGate()->evaluate([], [], '/nonexistent/gh', str_repeat('a', 64));
        self::assertSame(2, $result['exitCode']);
        self::assertSame('inconclusive', $result['verdict']);
    }

    public function testMissingEvidenceCannotPass(): void
    {
        $result = new ExecutableAdmissionGate()->evaluate(['I1' => true], [], '/nonexistent/gh', str_repeat('a', 64));
        self::assertSame(2, $result['exitCode']);
        self::assertSame(['I1'], $result['incomplete']);
    }

    public function testMissingArtifactCannotPass(): void
    {
        $digest = str_repeat('a', 64);
        $entry = [
            'attestation' => new ArtifactAttestation('/nonexistent/observation.json', $digest, '{}'),
            'signer' => ['repository' => 'owner/repo', 'revision' => str_repeat('a', 40), 'ref' => 'refs/heads/main', 'workflow' => '.github/workflows/assessment.yml'],
            'expected' => [],
            'artifacts' => [],
        ];
        $result = new ExecutableAdmissionGate()->evaluate(['I1' => true], [$entry], '/nonexistent/gh', $digest);
        self::assertSame(2, $result['exitCode']);
        self::assertSame(1, $result['invalidEvidence']);
    }
}
