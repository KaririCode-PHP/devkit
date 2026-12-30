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

    #[Test]
    public function rejectsInvalidPinsEvenWhenTheEntryRepeatsThemExactly(): void
    {
        foreach (array_keys(self::PINS) as $field) {
            $bad = [...self::PINS, $field => ''];
            self::assertFalse($this->context($bad)->accepts($this->expected($bad), $this->signer()), $field);
        }
    }

    #[Test]
    public function acceptsOnlyThePinnedExecution(): void
    {
        $context = $this->context(self::PINS);

        self::assertTrue($context->accepts($this->expected(self::PINS), $this->signer()));
        foreach (array_keys(self::PINS) as $field) {
            $tampered = $this->expected([...self::PINS, $field => 'tampered']);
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
        return new TrustedExecutionContext(...[...$pins, 'signer' => $this->signer()]);
    }

    /** @param array{repository: string, revision: string, lockSha256: string, environmentSha256: string, runId: string} $pins */
    private function expected(array $pins): ObservationContext
    {
        return new ObservationContext(
            'I1',
            new ObservationSubject($pins['repository'], $pins['revision'], str_repeat('e', 64), $pins['lockSha256']),
            new ObservationVerifier('check', str_repeat('f', 64)),
            new ObservationExecution($pins['runId'], VerifierOutcome::Completed, $pins['environmentSha256']),
        );
    }
}
