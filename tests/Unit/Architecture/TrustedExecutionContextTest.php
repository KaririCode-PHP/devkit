<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Architecture;

use KaririCode\Devkit\Architecture\ObservationContext;
use KaririCode\Devkit\Architecture\ObservationExecution;
use KaririCode\Devkit\Architecture\ObservationSubject;
use KaririCode\Devkit\Architecture\ObservationVerifier;
use KaririCode\Devkit\Architecture\TrustedExecutionContext;
use KaririCode\Devkit\Architecture\VerifierOutcome;
use KaririCode\Devkit\Security\ExpectedBuild;
use KaririCode\Devkit\ValueObject\GitRevision;
use KaririCode\Devkit\ValueObject\Sha256;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(TrustedExecutionContext::class)]
#[Group('fail-closed')]
final class TrustedExecutionContextTest extends TestCase
{
    private const array PINS = [
        'repository' => 'owner/repo',
        'revision' => 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb',
        'lockSha256' => 'cccccccccccccccccccccccccccccccccccccccccccccccccccccccccccccccc',
        'environmentSha256' => 'dddddddddddddddddddddddddddddddddddddddddddddddddddddddddddddddd',
        'runId' => 'run-1',
    ];

    private function signer(): ExpectedBuild
    {
        return new ExpectedBuild('owner/trusted', GitRevision::from(str_repeat('a', 40)), 'refs/heads/main', '.github/workflows/assessment.yml');
    }

    /** Another valid value of each pin. */
    private const array OTHERS = [
        'repository' => 'owner/other',
        'revision' => 'eeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeee',
        'lockSha256' => 'eeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeee',
        'environmentSha256' => 'eeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeee',
        'runId' => 'run-2',
    ];

    #[Test]
    public function acceptsOnlyThePinnedExecution(): void
    {
        $context = $this->context(self::PINS);

        self::assertTrue($context->accepts($this->expected(self::PINS), $this->signer()));
        foreach (self::OTHERS as $field => $other) {
            $tampered = $this->expected([...self::PINS, $field => $other]);
            self::assertFalse($context->accepts($tampered, $this->signer()), $field);
        }
        $signer = $this->signer();
        foreach ([
            'repository' => new ExpectedBuild('owner/other', $signer->revision, $signer->ref, $signer->workflow),
            'revision' => new ExpectedBuild($signer->repository, GitRevision::from(str_repeat('b', 40)), $signer->ref, $signer->workflow),
            'ref' => new ExpectedBuild($signer->repository, $signer->revision, 'refs/heads/untrusted', $signer->workflow),
            'workflow' => new ExpectedBuild($signer->repository, $signer->revision, $signer->ref, '.github/workflows/other.yml'),
        ] as $field => $other) {
            self::assertFalse($context->accepts($this->expected(self::PINS), $other), $field);
        }
    }

    /** @param array{repository: string, revision: string, lockSha256: string, environmentSha256: string, runId: string} $pins */
    private function context(array $pins): TrustedExecutionContext
    {
        return new TrustedExecutionContext(
            repository: $pins['repository'],
            revision: GitRevision::from($pins['revision']),
            lockSha256: Sha256::from($pins['lockSha256']),
            environmentSha256: Sha256::from($pins['environmentSha256']),
            runId: $pins['runId'],
            signer: $this->signer(),
        );
    }

    /** @param array{repository: string, revision: string, lockSha256: string, environmentSha256: string, runId: string} $pins */
    private function expected(array $pins): ObservationContext
    {
        return new ObservationContext(
            'I1',
            new ObservationSubject($pins['repository'], GitRevision::from($pins['revision']), Sha256::from(str_repeat('e', 64)), Sha256::from($pins['lockSha256'])),
            new ObservationVerifier('check', Sha256::from(str_repeat('f', 64))),
            new ObservationExecution($pins['runId'], VerifierOutcome::Completed, Sha256::from($pins['environmentSha256'])),
        );
    }
}
