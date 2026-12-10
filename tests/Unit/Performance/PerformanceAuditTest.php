<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Performance;

use InvalidArgumentException;
use KaririCode\Devkit\Performance\PerformanceEvidence;
use KaririCode\Devkit\Performance\PerformanceFinding;
use KaririCode\Devkit\Performance\PerformanceFindingSet;
use KaririCode\Devkit\Performance\PerformancePolicy;
use KaririCode\Devkit\Performance\PerformancePolicyEngine;
use KaririCode\Devkit\Performance\PerformanceRule;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(PerformanceFinding::class)]
#[CoversClass(PerformanceFindingSet::class)]
#[CoversClass(PerformancePolicy::class)]
#[CoversClass(PerformancePolicyEngine::class)]
#[CoversClass(PerformanceEvidence::class)]
#[CoversClass(PerformanceRule::class)]
final class PerformanceAuditTest extends TestCase
{
    #[Test]
    public function aFindingRoundTripsAndKeysOnItsIdentity(): void
    {
        $finding = PerformanceFinding::fromArray($this->record());

        $this->assertSame($this->record(), $finding->toArray());
        $this->assertSame(PerformanceRule::ShiftDrainedQueue, $finding->rule);
        $this->assertSame('KC-PERF-003:src/Queue.php:9:1', $finding->baselineKey());
        $this->assertSame(hash('sha256', 'KC-PERF-003:src/Queue.php:9:1'), $finding->fingerprint());
    }

    /** @param array<string, mixed> $changes */
    #[Test]
    #[DataProvider('invalidRecords')]
    public function refusesAnInvalidFinding(array $changes): void
    {
        $this->expectException(InvalidArgumentException::class);
        PerformanceFinding::fromArray([...$this->record(), ...$changes]);
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function invalidRecords(): iterable
    {
        yield 'extra field' => [['tier' => 'deterministic']];
        yield 'other schema' => [['schema_version' => '2.0']];
        yield 'other provider' => [['provider' => 'other']];
        yield 'unknown rule' => [['rule' => 'KC-PERF-026']];
        yield 'rule not a string' => [['rule' => 3]];
        yield 'parent directory' => [['subject' => '../src/Queue.php']];
        yield 'current directory' => [['subject' => 'src/./Queue.php']];
        yield 'absolute path' => [['subject' => '/src/Queue.php']];
        yield 'line zero' => [['line' => 0]];
        yield 'occurrence as text' => [['occurrence' => '1']];
        yield 'short digest' => [['provider_sha256' => 'abc']];
        yield 'version with a space' => [['provider_version' => '1 0']];
    }

    #[Test]
    public function theSetRemovesRepeatsAndOrdersByFileAndLine(): void
    {
        $b = PerformanceFinding::fromArray([...$this->record(), 'subject' => 'src/B.php', 'line' => 2]);
        $a10 = PerformanceFinding::fromArray([...$this->record(), 'subject' => 'src/A.php', 'line' => 10]);
        $a9 = PerformanceFinding::fromArray([...$this->record(), 'subject' => 'src/A.php', 'line' => 9]);

        $this->assertSame([$a9, $a10, $b], PerformanceFindingSet::normalize([$b, $a10, $a9, $a10]));
    }

    #[Test]
    public function thePolicyBlocksWhatNoBaselineAcceptsAndFailsOnAStaleEntry(): void
    {
        $finding = PerformanceFinding::fromArray($this->record());
        $engine = new PerformancePolicyEngine();

        $blocked = $engine->evaluate(new PerformancePolicy(), [$finding]);
        $this->assertSame(1, $blocked['exit_code']);
        $this->assertSame([$finding], $blocked['blocking']);

        $accepted = $engine->evaluate(new PerformancePolicy(), [$finding], ['KC-PERF-003:src/Queue.php:9:1' => 'Three entries at most.']);
        $this->assertTrue($accepted['passed']);
        $this->assertSame(1, $accepted['suppressed']);

        $stale = $engine->evaluate(new PerformancePolicy(), [], ['KC-PERF-003:src/Queue.php:9:1' => 'Fixed.']);
        $this->assertSame(1, $stale['exit_code']);
        $this->assertSame(['KC-PERF-003:src/Queue.php:9:1'], $stale['stale_baseline']);

        $disabled = $engine->evaluate(PerformancePolicy::fromArray(['disabled_rules' => ['KC-PERF-003', 'KC-PERF-001']]), [$finding]);
        $this->assertTrue($disabled['passed']);
    }

    #[Test]
    public function thePolicyReadsItsSettings(): void
    {
        $policy = PerformancePolicy::fromArray(['disabled_rules' => ['KC-PERF-003', 'KC-PERF-001', 'KC-PERF-003'], 'audit_baseline' => 'accepted.json', 'modes' => ['jit']]);

        $this->assertSame([PerformanceRule::LinearSearchOfGrowingArray, PerformanceRule::ShiftDrainedQueue], $policy->disabledRules);
        $this->assertSame('accepted.json', $policy->baseline);
        $this->assertTrue($policy->isDisabled(PerformanceRule::ShiftDrainedQueue));
        $this->assertFalse($policy->isDisabled(PerformanceRule::MergeAccumulation));
    }

    #[Test]
    public function thePolicyRefusesDisabledRulesThatAreNotAList(): void
    {
        $this->expectExceptionMessage('performance.disabled_rules: expected a list of rule IDs.');
        PerformancePolicy::fromArray(['disabled_rules' => 'KC-PERF-001']);
    }

    #[Test]
    #[DataProvider('baselines')]
    public function readsABaselineOfReasons(string $json, ?string $message): void
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'kcode-perf-baseline-');
        file_put_contents($file, $json);

        try {
            if (null !== $message) {
                $this->expectExceptionMessage($message);
            }
            $this->assertSame(['KC-PERF-001:src/A.php:1:1' => 'Small.'], PerformancePolicyEngine::loadBaseline($file));
        } finally {
            unlink($file);
        }
    }

    /** @return iterable<string, array{string, string|null}> */
    public static function baselines(): iterable
    {
        yield 'valid' => ['{"KC-PERF-001:src/A.php:1:1": "Small."}', null];
        yield 'blank reason' => ['{"KC-PERF-001:src/A.php:1:1": "  "}', 'non-empty reasons'];
        yield 'list' => ['["Small."]', 'non-empty reasons'];
        yield 'not JSON' => ['{', 'non-empty reasons'];
    }

    #[Test]
    public function aMissingBaselineIsRefused(): void
    {
        $this->expectExceptionMessage('Cannot read the performance baseline /missing.json (at most 1 MiB).');
        PerformancePolicyEngine::loadBaseline('/missing.json');
    }

    #[Test]
    public function theEvidenceIsSealedAndExportsSarif(): void
    {
        $finding = PerformanceFinding::fromArray($this->record());
        $evidence = new PerformanceEvidence('perf:audit', str_repeat('a', 40), 'failed', [$finding, $finding], ['files_scanned' => 1]);

        $document = $evidence->toArray();
        $sealed = $document;
        unset($sealed['evidence_sha256']);

        $this->assertSame(1, $evidence->exitCode());
        $this->assertSame(1, $document['findings_count']);
        $this->assertSame(hash('sha256', json_encode($sealed, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES)), $document['evidence_sha256']);

        $sarif = $evidence->toSarif('1.7.0');
        $this->assertIsArray($sarif['runs']);
        $this->assertSame('KC-PERF-003', $sarif['runs'][0]['results'][0]['ruleId']);
        $this->assertSame($finding->fingerprint(), $sarif['runs'][0]['results'][0]['partialFingerprints']['kcodePerformanceFinding/v1']);
        $this->assertSame(PerformanceRule::ShiftDrainedQueue->remedy(), $sarif['runs'][0]['tool']['driver']['rules'][2]['help']['text']);
    }

    /** @return list<array{string, string, string}> */
    public static function invalidHeaders(): array
    {
        return [['perf:bench', str_repeat('a', 40), 'passed'], ['perf:audit', 'HEAD', 'passed'], ['perf:audit', str_repeat('a', 40), 'skipped']];
    }

    #[Test]
    #[DataProvider('invalidHeaders')]
    public function refusesAnInvalidEvidenceHeader(string $command, string $revision, string $status): void
    {
        $this->expectException(InvalidArgumentException::class);
        new PerformanceEvidence($command, $revision, $status, [], []);
    }

    #[Test]
    public function eachRuleHasItsProofWorkloads(): void
    {
        foreach (PerformanceRule::cases() as $rule) {
            $this->assertNotSame('', $rule->summary());
            $this->assertNotSame('', $rule->remedy());
            $this->assertFileExists(\dirname(__DIR__, 3) . '/tests/Fixtures/performance/' . $rule->value . '/flagged.php');
            $this->assertFileExists(\dirname(__DIR__, 3) . '/tests/Fixtures/performance/' . $rule->value . '/clean.php');
        }
    }

    /** @return array<string, mixed> */
    private function record(): array
    {
        return [
            'schema_version' => '1.0',
            'provider' => 'devkit-perf-audit',
            'provider_version' => '1.7.0',
            'provider_sha256' => str_repeat('f', 64),
            'rule' => 'KC-PERF-003',
            'subject' => 'src/Queue.php',
            'line' => 9,
            'occurrence' => 1,
        ];
    }
}
