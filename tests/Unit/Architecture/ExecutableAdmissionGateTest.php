<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Architecture;

use KaririCode\Devkit\Architecture\AdmissionDecision;
use KaririCode\Devkit\Architecture\AdmissionVerdict;
use KaririCode\Devkit\Architecture\ExecutableAdmissionGate;
use KaririCode\Devkit\Architecture\PinnedPlan;
use KaririCode\Devkit\Architecture\PinnedVerifier;
use KaririCode\Devkit\Architecture\TrustedExecutionContext;
use KaririCode\Devkit\Security\ExpectedBuild;
use KaririCode\Devkit\ValueObject\GitRevision;
use KaririCode\Devkit\ValueObject\Sha256;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(ExecutableAdmissionGate::class)]
#[CoversClass(PinnedPlan::class)]
#[Group('fail-closed')]
final class ExecutableAdmissionGateTest extends TestCase
{
    #[Test]
    public function missingEvidenceCannotPass(): void
    {
        $catalog = '{"schemaVersion":"0.1","requirements":[{"id":"I1"}]}';
        $digest = Sha256::from(str_repeat('a', 64));
        $policy = json_encode([
            'schemaVersion' => '0.2',
            'specification' => '4.8.1',
            'arfa' => '1.3',
            'catalogSha256' => hash('sha256', $catalog),
            'required' => ['I1' => true],
            'verifiers' => ['v' => $digest->digits],
            'requirementVerifiers' => ['I1' => 'v'],
        ], JSON_THROW_ON_ERROR);
        $context = new TrustedExecutionContext(
            repository: 'owner/repo',
            revision: GitRevision::from(str_repeat('a', 40)),
            lockSha256: $digest,
            environmentSha256: $digest,
            runId: 'run-1',
            signer: new ExpectedBuild(
                repository: 'owner/trusted',
                revision: GitRevision::from(str_repeat('a', 40)),
                ref: 'refs/heads/main',
                workflow: '.github/workflows/assessment.yml',
            ),
        );
        $verifier = new PinnedVerifier('/nonexistent/gh', $digest);
        $gate = new ExecutableAdmissionGate();
        self::assertEquals(
            new AdmissionDecision(AdmissionVerdict::Inconclusive, rejected: [], incomplete: ['I1']),
            $gate->evaluatePinned(plan: new PinnedPlan($policy, Sha256::of($policy), $catalog), entries: [], verifier: $verifier, context: $context),
        );
        self::assertEquals(
            new AdmissionDecision(AdmissionVerdict::Inconclusive, rejected: [], incomplete: [], invalidEvidence: 1),
            $gate->evaluatePinned(plan: new PinnedPlan($policy, $digest, $catalog), entries: [], verifier: $verifier, context: $context),
        );
    }
}
