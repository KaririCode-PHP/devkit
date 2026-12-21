<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Architecture;

use KaririCode\Devkit\Architecture\ExecutableAdmissionGate;
use KaririCode\Devkit\Architecture\TrustedExecutionContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(ExecutableAdmissionGate::class)]
#[Group('fail-closed')]
final class ExecutableAdmissionGateTest extends TestCase
{
    #[Test]
    public function missingEvidenceCannotPass(): void
    {
        $catalog = '{"schemaVersion":"0.1","requirements":[{"id":"I1"}]}';
        $digest = str_repeat('a', 64);
        $policy = json_encode([
            'schemaVersion' => '0.2',
            'specification' => '4.8.1',
            'arfa' => '1.3',
            'catalogSha256' => hash('sha256', $catalog),
            'required' => ['I1' => true],
            'verifiers' => ['v' => $digest],
            'requirementVerifiers' => ['I1' => 'v'],
        ], JSON_THROW_ON_ERROR);
        $context = new TrustedExecutionContext(
            repository: 'owner/repo',
            revision: str_repeat('a', 40),
            lockSha256: $digest,
            environmentSha256: $digest,
            runId: 'run-1',
            signer: [
                'repository' => 'owner/trusted',
                'revision' => str_repeat('a', 40),
                'ref' => 'refs/heads/main',
                'workflow' => '.github/workflows/assessment.yml',
            ],
        );
        $gate = new ExecutableAdmissionGate();
        $result = $gate->evaluatePinned(
            inputs: ['policyBytes' => $policy, 'policyDigest' => hash('sha256', $policy), 'catalogBytes' => $catalog],
            entries: [],
            verifier: ['path' => '/nonexistent/gh', 'digest' => $digest],
            context: $context,
        );
        self::assertSame(2, $result['exitCode']);
        self::assertSame(['I1'], $result['incomplete']);
        $result = $gate->evaluatePinned(
            inputs: ['policyBytes' => $policy, 'policyDigest' => $digest, 'catalogBytes' => $catalog],
            entries: [],
            verifier: ['path' => '/nonexistent/gh', 'digest' => $digest],
            context: $context,
        );
        self::assertSame(2, $result['exitCode']);
        self::assertSame(1, $result['invalidEvidence']);
    }
}
