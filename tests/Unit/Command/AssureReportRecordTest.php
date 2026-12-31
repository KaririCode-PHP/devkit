<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Command;

use KaririCode\Devkit\Command\AssureMode;
use KaririCode\Devkit\Command\AssureReport;
use KaririCode\Devkit\Command\AssureReportRecord;
use KaririCode\Devkit\Core\AssuranceControl;
use KaririCode\Devkit\Core\AssuranceDecision;
use KaririCode\Devkit\Core\AssurancePlan;
use KaririCode\Devkit\Core\AssuranceProfile;
use KaririCode\Devkit\Core\CheckOutcome;
use KaririCode\Devkit\Core\ControlReason;
use KaririCode\Devkit\Core\ControlResult;
use KaririCode\Devkit\Core\DecisionReason;
use KaririCode\Devkit\Core\DecisionReasonKind;
use KaririCode\Devkit\ValueObject\Sha256;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(AssureReport::class)]
#[CoversClass(AssureReportRecord::class)]
final class AssureReportRecordTest extends TestCase
{
    private const array NOTHING = [
        'schema_version' => '1.0',
        'command' => 'assure',
        'mode' => 'run',
        'outcome' => 'incomplete',
        'exit_code' => 2,
        'profile' => null,
        'controls' => [],
        'disabled' => [],
        'results' => [],
        'decision' => null,
        'summary_sha256' => null,
        'verified' => null,
    ];

    #[Test]
    public function aRunIsReportedWithItsPlanItsResultsAndItsDecision(): void
    {
        $plan = AssurancePlan::resolve(['profiles' => ['fast' => ['style' => false]]], AssuranceProfile::Fast);
        $results = [new ControlResult(AssuranceControl::StaticAnalysis, ControlReason::Findings, 1, 250)];
        $report = new AssureReport(AssureMode::Run, CheckOutcome::Failed, $plan, $results, AssuranceDecision::of($plan->controls, $results), Sha256::from(str_repeat('d', 64)));

        $this->assertSame([
            'schema_version' => '1.0',
            'command' => 'assure',
            'mode' => 'run',
            'outcome' => 'failed',
            'exit_code' => 1,
            'profile' => 'fast',
            'controls' => [['id' => 'static-analysis', 'category' => 'quality', 'command' => ['analyse'], 'required' => true, 'origin' => 'profile']],
            'disabled' => ['style'],
            'results' => [['id' => 'static-analysis', 'status' => 'failed', 'reason' => 'findings', 'exit_code' => 1, 'duration_ms' => 250, 'evidence' => []]],
            'decision' => ['outcome' => 'failed', 'reasons' => ['control_failed:static-analysis']],
            'summary_sha256' => str_repeat('d', 64),
            'verified' => null,
        ], AssureReportRecord::fields($report));
    }

    #[Test]
    public function aPlanThatWasShownIsPlannedAndNotPassed(): void
    {
        $fields = AssureReportRecord::fields(new AssureReport(AssureMode::Plan, CheckOutcome::Passed, AssurancePlan::resolve([], AssuranceProfile::Fast)));

        $this->assertSame([...self::NOTHING, 'mode' => 'plan', 'outcome' => 'planned', 'exit_code' => 0, 'profile' => 'fast', 'controls' => [
            ['id' => 'style', 'category' => 'quality', 'command' => ['cs:fix', '--check'], 'required' => true, 'origin' => 'profile'],
            ['id' => 'static-analysis', 'category' => 'quality', 'command' => ['analyse'], 'required' => true, 'origin' => 'profile'],
        ]], $fields);
        $this->assertSame([...self::NOTHING, 'mode' => 'plan'], AssureReportRecord::fields(new AssureReport(AssureMode::Plan, CheckOutcome::Incomplete)));
    }

    #[Test]
    public function aCallThatEstablishedNothingIsIncomplete(): void
    {
        $this->assertSame([...self::NOTHING, 'mode' => 'invalid'], AssureReportRecord::fields(new AssureReport(AssureMode::Invalid, CheckOutcome::Incomplete)));
        $this->assertSame(self::NOTHING, AssureReportRecord::fields(new AssureReport(AssureMode::Run, CheckOutcome::Incomplete)));
    }

    #[Test]
    public function onlyAVerificationSaysWhetherASummaryVerified(): void
    {
        $decision = new AssuranceDecision([new DecisionReason(DecisionReasonKind::ControlError, AssuranceControl::Tests)]);

        // A summary that records an incomplete decision still verifies.
        $this->assertSame(
            [...self::NOTHING, 'mode' => 'verify', 'decision' => ['outcome' => 'incomplete', 'reasons' => ['control_error:tests']], 'verified' => true],
            AssureReportRecord::fields(new AssureReport(AssureMode::Verify, CheckOutcome::Incomplete, decision: $decision)),
        );
        $this->assertSame([...self::NOTHING, 'mode' => 'verify', 'verified' => false], AssureReportRecord::fields(new AssureReport(AssureMode::Verify, CheckOutcome::Incomplete)));
    }
}
