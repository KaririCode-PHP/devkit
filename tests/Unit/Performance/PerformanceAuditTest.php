<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Performance;

use InvalidArgumentException;
use KaririCode\Devkit\Performance\AuditScope;
use KaririCode\Devkit\Performance\PerformanceEvidence;
use KaririCode\Devkit\Performance\PerformanceFinding;
use KaririCode\Devkit\Performance\PerformanceFindingReader;
use KaririCode\Devkit\Performance\PerformanceFindingSet;
use KaririCode\Devkit\Performance\PerformancePolicy;
use KaririCode\Devkit\Performance\PerformancePolicyEngine;
use KaririCode\Devkit\Performance\PerformanceReport;
use KaririCode\Devkit\Performance\PerformanceRule;
use KaririCode\Devkit\Performance\PerformanceSettings;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(PerformanceFinding::class)]
#[CoversClass(PerformanceFindingReader::class)]
#[CoversClass(PerformanceFindingSet::class)]
#[CoversClass(PerformancePolicy::class)]
#[CoversClass(PerformanceSettings::class)]
#[CoversClass(PerformancePolicyEngine::class)]
#[CoversClass(PerformanceEvidence::class)]
#[CoversClass(PerformanceReport::class)]
#[CoversClass(PerformanceRule::class)]
#[CoversClass(AuditScope::class)]
final class PerformanceAuditTest extends TestCase
{
    #[Test]
    public function aFindingRoundTripsAndKeysOnItsIdentity(): void
    {
        $finding = PerformanceFindingReader::read($this->record());

        $this->assertSame($this->record(), PerformanceReport::findingRecord($finding));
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
        PerformanceFindingReader::read([...$this->record(), ...$changes]);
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
        yield 'empty segment' => [['subject' => 'src//Queue.php']];
        yield 'directory' => [['subject' => 'src/']];
        yield 'no file' => [['subject' => '']];
        yield 'escape sequence in the name' => [['subject' => "src/\e[31mQueue.php"]];
        yield 'C1 control in the name' => [['subject' => "src/\u{9B}Queue.php"]];
        yield 'name that is not UTF-8' => [['subject' => "src/\xFFQueue.php"]];
        yield 'file not a string' => [['subject' => 3]];
        yield 'file too long' => [['subject' => str_repeat('a/', 512) . 'Queue.php']];
        yield 'line zero' => [['line' => 0]];
        yield 'occurrence as text' => [['occurrence' => '1']];
        yield 'digest not a string' => [['provider_sha256' => 1]];
        yield 'short digest' => [['provider_sha256' => 'abc']];
        yield 'version with a space' => [['provider_version' => '1 0']];
    }

    #[Test]
    public function typedConstructionAlsoRejectsAnInvalidPosition(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new PerformanceFinding(PerformanceRule::ShiftDrainedQueue, 'src/Queue.php', 0, 1, '1.0', str_repeat('a', 64));
    }

    #[Test]
    public function aFileNameMayHoldSpacesLettersAndColonsAndIsEncodedAsAUri(): void
    {
        $finding = PerformanceFindingReader::read([...$this->record(), 'subject' => 'src/Fila de espera: ação.php']);

        $this->assertSame('KC-PERF-003:src/Fila de espera: ação.php:9:1', $finding->baselineKey());
        $this->assertSame('src/Fila%20de%20espera%3A%20a%C3%A7%C3%A3o.php', $finding->uri());
    }

    #[Test]
    public function theSetRemovesRepeatsAndOrdersByFileAndLine(): void
    {
        $b = PerformanceFindingReader::read([...$this->record(), 'subject' => 'src/B.php', 'line' => 2]);
        $a10 = PerformanceFindingReader::read([...$this->record(), 'subject' => 'src/A.php', 'line' => 10]);
        $a9 = PerformanceFindingReader::read([...$this->record(), 'subject' => 'src/A.php', 'line' => 9]);

        $this->assertSame([$a9, $a10, $b], PerformanceFindingSet::normalize([$b, $a10, $a9, $a10]));
    }

    #[Test]
    public function thePolicyBlocksWhatNoBaselineAcceptsAndFailsOnAStaleEntry(): void
    {
        $finding = PerformanceFindingReader::read($this->record());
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

        $disabled = $engine->evaluate(PerformanceSettings::policy(['disabled_rules' => ['KC-PERF-003', 'KC-PERF-001']]), [$finding]);
        $this->assertTrue($disabled['passed']);
    }

    #[Test]
    public function anEntryOfADisabledRuleStaysWhileItsFindingDoes(): void
    {
        $finding = PerformanceFindingReader::read($this->record());
        $policy = PerformanceSettings::policy(['disabled_rules' => ['KC-PERF-003']]);
        $baseline = ['KC-PERF-003:src/Queue.php:9:1' => 'Three entries at most.'];
        $engine = new PerformancePolicyEngine();

        $this->assertTrue($engine->evaluate($policy, [$finding], $baseline)['passed']);
        $this->assertSame(['KC-PERF-003:src/Queue.php:9:1'], $engine->evaluate($policy, [], $baseline)['stale_baseline']);
    }

    #[Test]
    public function onlyAnEntryOfAFileTheRunJudgedIsStale(): void
    {
        $baseline = [
            'KC-PERF-001:src/Other/Q.php:4:1' => 'Small.',
            'KC-PERF-001:src/Otherwise.php:4:1' => 'Small.',
            'KC-PERF-001:src/Broken.php:4:1' => 'Small.',
            'KC-PERF-001:lib/Gone.php:4:1' => 'Small.',
        ];
        $engine = new PerformancePolicyEngine();

        $limited = $engine->evaluate(new PerformancePolicy(), [], $baseline, new AuditScope(['src/Other'], ['src/Broken.php']));
        $this->assertSame(['KC-PERF-001:src/Other/Q.php:4:1'], $limited['stale_baseline']);

        $file = $engine->evaluate(new PerformancePolicy(), [], $baseline, new AuditScope(['src/Otherwise.php']));
        $this->assertSame(['KC-PERF-001:src/Otherwise.php:4:1'], $file['stale_baseline']);

        $root = $engine->evaluate(new PerformancePolicy(), [], $baseline, new AuditScope([''], ['src/Broken.php']));
        $this->assertSame(['KC-PERF-001:lib/Gone.php:4:1', 'KC-PERF-001:src/Other/Q.php:4:1', 'KC-PERF-001:src/Otherwise.php:4:1'], $root['stale_baseline']);
        $this->assertFalse($root['passed']);
    }

    #[Test]
    public function aKeyThatNamesNoFileIsJudged(): void
    {
        $this->assertTrue(new AuditScope([])->judges('src/Queue.php'));
        $this->assertFalse(new AuditScope([])->judges('KC-PERF-001:src/Queue.php:1:1'));
        $this->assertTrue(new AuditScope(['src'])->judges('KC-PERF-001:src/a:1.php:1:1'));
    }

    #[Test]
    public function thePolicyReadsItsSettings(): void
    {
        $policy = PerformanceSettings::policy(['disabled_rules' => ['KC-PERF-003', 'KC-PERF-001', 'KC-PERF-003'], 'audit_baseline' => 'accepted.json', 'modes' => ['jit']]);

        $this->assertSame([PerformanceRule::LinearSearchOfGrowingArray, PerformanceRule::ShiftDrainedQueue], $policy->disabledRules);
        $this->assertSame('accepted.json', $policy->baseline);
        $this->assertTrue($policy->isDisabled(PerformanceRule::ShiftDrainedQueue));
        $this->assertFalse($policy->isDisabled(PerformanceRule::MergeAccumulation));
    }

    #[Test]
    public function thePolicyRefusesDisabledRulesThatAreNotAList(): void
    {
        $this->expectExceptionMessage('performance.disabled_rules: expected a list of rule IDs.');
        PerformanceSettings::policy(['disabled_rules' => 'KC-PERF-001']);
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
        yield 'key without a rule' => ['{"src/A.php:1:1": "Small."}', 'finding keys (rule:file:line:occurrence)'];
        yield 'key with line zero' => ['{"KC-PERF-001:src/A.php:0:1": "Small."}', 'finding keys (rule:file:line:occurrence)'];
        yield 'numeric key' => ['{"12": "Small."}', 'finding keys (rule:file:line:occurrence)'];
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
        $finding = PerformanceFindingReader::read($this->record());
        $evidence = new PerformanceEvidence('perf:audit', str_repeat('a', 40), 'failed', [$finding, $finding], ['files_scanned' => 1]);

        $document = PerformanceReport::jsonDocument($evidence);
        $sealed = $document;
        unset($sealed['evidence_sha256']);

        $this->assertSame(1, $evidence->exitCode());
        $this->assertSame(1, $document['findings_count']);
        $this->assertSame(hash('sha256', json_encode($sealed, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES)), $document['evidence_sha256']);

        $sarif = PerformanceReport::sarifDocument($evidence, '1.7.0');
        $this->assertIsArray($sarif['runs']);
        $this->assertSame('KC-PERF-003', $sarif['runs'][0]['results'][0]['ruleId']);
        $this->assertSame($finding->fingerprint(), $sarif['runs'][0]['results'][0]['partialFingerprints']['kcodePerformanceFinding/v1']);
        $this->assertSame('src/Queue.php', $sarif['runs'][0]['results'][0]['locations'][0]['physicalLocation']['artifactLocation']['uri']);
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
