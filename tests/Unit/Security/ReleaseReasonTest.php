<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Security;

use KaririCode\Devkit\Security\ControlStatus;
use KaririCode\Devkit\Security\ReleaseControl;
use KaririCode\Devkit\Security\ReleaseControlId;
use KaririCode\Devkit\Security\ReleaseReason;
use KaririCode\Devkit\Security\ReleaseVerdict;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(ControlStatus::class)]
#[CoversClass(ReleaseControl::class)]
#[CoversClass(ReleaseReason::class)]
#[CoversClass(ReleaseVerdict::class)]
final class ReleaseReasonTest extends TestCase
{
    #[Test]
    #[DataProvider('reasons')]
    public function belongsToOneStatusAndSaysWhatToDoUnlessItIsAPass(ReleaseReason $reason, ControlStatus $status, bool $advises): void
    {
        $this->assertSame($status, $reason->status());
        $this->assertSame($advises, null !== $reason->remediation());
    }

    /** @return iterable<string, array{ReleaseReason, ControlStatus, bool}> */
    public static function reasons(): iterable
    {
        $passed = [ReleaseReason::ChecksumMatch, ReleaseReason::Verified, ReleaseReason::NoBlockingFindings, ReleaseReason::Complete];
        $reported = [ReleaseReason::AllIdentified, ReleaseReason::NotAllIdentified];
        $failed = [
            ReleaseReason::ChecksumMismatch, ReleaseReason::NotVerified, ReleaseReason::PredicateMismatch, ReleaseReason::SubjectMismatch,
            ReleaseReason::IssuerMismatch, ReleaseReason::RepositoryMismatch, ReleaseReason::RevisionMismatch, ReleaseReason::RefMismatch,
            ReleaseReason::WorkflowMismatch, ReleaseReason::RunnerMismatch, ReleaseReason::BlockingFindings,
        ];
        foreach (ReleaseReason::cases() as $reason) {
            yield $reason->value => match (true) {
                \in_array($reason, $passed, true) => [$reason, ControlStatus::Passed, false],
                \in_array($reason, $reported, true) => [$reason, ControlStatus::Reported, false],
                \in_array($reason, $failed, true) => [$reason, ControlStatus::Failed, true],
                default => [$reason, ControlStatus::Incomplete, true],
            };
        }
    }

    /** @param list<ReleaseReason> $reasons */
    #[Test]
    #[DataProvider('controls')]
    public function decidesTheVerdictOnTheWeakestControl(array $reasons, ReleaseVerdict $expected, string $sentence): void
    {
        $verdict = ReleaseVerdict::of(array_map(static fn(ReleaseReason $reason): ReleaseControl => new ReleaseControl(ReleaseControlId::Provenance, $reason), $reasons));

        $this->assertSame($expected, $verdict);
        $this->assertStringStartsWith($sentence, $verdict->sentence());
    }

    /** @return iterable<string, array{list<ReleaseReason>, ReleaseVerdict, string}> */
    public static function controls(): iterable
    {
        yield 'passed and reported' => [[ReleaseReason::Verified, ReleaseReason::NotAllIdentified], ReleaseVerdict::Admitted, 'Result: admitted.'];
        yield 'one failed' => [[ReleaseReason::Verified, ReleaseReason::BlockingFindings], ReleaseVerdict::Rejected, 'Result: rejected.'];
        yield 'one not evaluated' => [[ReleaseReason::Verified, ReleaseReason::ToolTimeout], ReleaseVerdict::Incomplete, 'Result: incomplete.'];
        yield 'one failed and one not evaluated' => [[ReleaseReason::BlockingFindings, ReleaseReason::ToolTimeout], ReleaseVerdict::Incomplete, 'Result: incomplete.'];
    }
}
