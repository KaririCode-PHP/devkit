<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Security;

use KaririCode\Devkit\Security\FindingCategory;
use KaririCode\Devkit\Security\FindingClassification;
use KaririCode\Devkit\Security\PolicyDecision;
use KaririCode\Devkit\Security\PolicyDecisionRecord;
use KaririCode\Devkit\Security\PolicyOutcome;
use KaririCode\Devkit\Security\PolicyReason;
use KaririCode\Devkit\Security\PolicyReasonKind;
use KaririCode\Devkit\Security\ScanStatus;
use KaririCode\Devkit\Security\SecurityFinding;
use KaririCode\Devkit\Security\SecurityFindingRecord;
use KaririCode\Devkit\Security\Severity;
use KaririCode\Devkit\Security\SubjectKind;
use KaririCode\Devkit\ValueObject\Sha256;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(PolicyDecision::class)]
#[CoversClass(PolicyDecisionRecord::class)]
#[CoversClass(PolicyOutcome::class)]
#[CoversClass(PolicyReason::class)]
#[CoversClass(PolicyReasonKind::class)]
final class PolicyDecisionTest extends TestCase
{
    /** @param list<PolicyReason> $reasons */
    #[Test]
    #[DataProvider('decisions')]
    public function namesTheOutcomeOfADecision(array $reasons, PolicyOutcome $expected, int $blocking): void
    {
        $decision = new PolicyDecision($reasons);

        $this->assertSame($expected, $decision->outcome());
        $this->assertSame(PolicyOutcome::Passed === $expected, $decision->passed);
        $this->assertSame($blocking, $decision->blockingFindingCount());
    }

    /** @return iterable<string, array{list<PolicyReason>, PolicyOutcome, int}> */
    public static function decisions(): iterable
    {
        $blocks = PolicyReason::blockingFinding('semgrep', self::finding('rule.a'));

        yield 'nothing blocks' => [[], PolicyOutcome::Passed, 0];
        yield 'findings block' => [[$blocks, PolicyReason::blockingFinding('gitleaks', self::finding('rule.b'))], PolicyOutcome::Failed, 2];
        yield 'a finding reported twice blocks once' => [[$blocks, $blocks], PolicyOutcome::Failed, 1];
        yield 'a required provider is missing' => [[PolicyReason::missing('semgrep')], PolicyOutcome::Incomplete, 0];
        yield 'a provider did not complete' => [[PolicyReason::incomplete('gitleaks', ScanStatus::Timeout)], PolicyOutcome::Incomplete, 0];
        yield 'findings block and a provider did not complete' => [[$blocks, PolicyReason::incomplete('gitleaks', ScanStatus::Error)], PolicyOutcome::Incomplete, 1];
        yield 'any other reason' => [[PolicyReason::duplicate('semgrep')], PolicyOutcome::Incomplete, 0];
    }

    #[Test]
    public function recordsEachReasonOnceInTheByteOrderOfItsText(): void
    {
        $finding = self::finding('rule.a');
        $digest = hash('sha256', SecurityFindingRecord::canonicalJson($finding));
        $reasons = [
            PolicyReason::unregistered('zeta'),
            PolicyReason::incomplete('semgrep', ScanStatus::Timeout),
            PolicyReason::missing('audit'),
            PolicyReason::scopeMismatch('audit'),
            PolicyReason::pinMismatch('audit'),
            PolicyReason::findingOriginMismatch('audit'),
            PolicyReason::duplicate('audit'),
            PolicyReason::blockingFinding('semgrep', $finding),
            PolicyReason::missing('audit'),
        ];
        $expected = [
            'passed' => false,
            'reasons' => [
                'blocking_finding:semgrep:' . $digest, 'duplicate:audit', 'finding_origin_mismatch:audit', 'incomplete:semgrep:timeout',
                'missing:audit', 'pin_mismatch:audit', 'scope_mismatch:audit', 'unregistered:zeta',
            ],
        ];

        $this->assertSame($expected, PolicyDecisionRecord::fields(new PolicyDecision($reasons)));
        $this->assertSame($expected, PolicyDecisionRecord::fields(new PolicyDecision(array_reverse($reasons))));
        $this->assertSame(['passed' => true, 'reasons' => []], PolicyDecisionRecord::fields(new PolicyDecision([])));
    }

    private static function finding(string $rule): SecurityFinding
    {
        return new SecurityFinding('semgrep', '1.0', Sha256::from(str_repeat('a', 64)), FindingCategory::Sast, SubjectKind::Source, 'src/A.php', 1, $rule, 'case-1', new FindingClassification(Severity::High));
    }
}
