<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Performance;

use InvalidArgumentException;
use KaririCode\Devkit\Core\CheckOutcome;
use KaririCode\Devkit\Exception\IncompletePerformanceScanException;
use KaririCode\Devkit\Exception\InvalidPerformanceFindingException;
use KaririCode\Devkit\Exception\InvalidPerformancePolicyException;
use KaririCode\Devkit\Performance\AcceptedFinding;
use KaririCode\Devkit\Performance\AuditEvaluation;
use KaririCode\Devkit\Performance\AuditOutcome;
use KaririCode\Devkit\Performance\AuditScan;
use KaririCode\Devkit\Performance\AuditScanReader;
use KaririCode\Devkit\Performance\AuditScope;
use KaririCode\Devkit\Performance\PerformanceEvidence;
use KaririCode\Devkit\Performance\PerformanceEvidenceRecord;
use KaririCode\Devkit\Performance\PerformanceFinding;
use KaririCode\Devkit\Performance\PerformanceFindingReader;
use KaririCode\Devkit\Performance\PerformanceFindingRecord;
use KaririCode\Devkit\Performance\PerformanceFindingSet;
use KaririCode\Devkit\Performance\PerformancePolicy;
use KaririCode\Devkit\Performance\PerformancePolicyEngine;
use KaririCode\Devkit\Performance\PerformanceRule;
use KaririCode\Devkit\Performance\PerformanceSarifRecord;
use KaririCode\Devkit\Performance\PerformanceSettings;
use KaririCode\Devkit\Tests\Unit\Support\Versions;
use KaririCode\Devkit\ValueObject\GitRevision;
use KaririCode\Devkit\ValueObject\Sha256;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(PerformanceFinding::class)]
#[CoversClass(PerformanceFindingReader::class)]
#[CoversClass(PerformanceFindingRecord::class)]
#[CoversClass(PerformanceFindingSet::class)]
#[CoversClass(PerformancePolicy::class)]
#[CoversClass(PerformanceSettings::class)]
#[CoversClass(PerformancePolicyEngine::class)]
#[CoversClass(PerformanceEvidence::class)]
#[CoversClass(PerformanceEvidenceRecord::class)]
#[CoversClass(PerformanceSarifRecord::class)]
#[CoversClass(PerformanceRule::class)]
#[CoversClass(AuditEvaluation::class)]
#[CoversClass(AuditOutcome::class)]
#[CoversClass(AuditScan::class)]
#[CoversClass(AuditScanReader::class)]
#[CoversClass(AuditScope::class)]
#[CoversClass(CheckOutcome::class)]
#[CoversClass(AcceptedFinding::class)]
#[CoversClass(IncompletePerformanceScanException::class)]
#[CoversClass(InvalidPerformanceFindingException::class)]
#[CoversClass(InvalidPerformancePolicyException::class)]
final class PerformanceAuditTest extends TestCase
{
    #[Test]
    public function aFindingRoundTripsAndKeysOnItsIdentity(): void
    {
        $finding = PerformanceFindingReader::read($this->record());

        $this->assertSame($this->record(), PerformanceFindingRecord::fields($finding));
        $this->assertSame(PerformanceRule::ShiftDrainedQueue, $finding->rule);
        $this->assertSame('KC-PERF-003:src/Queue.php:9:1', $finding->baselineKey());
        $this->assertSame(hash('sha256', 'KC-PERF-003:src/Queue.php:9:1'), $finding->fingerprint()->digits);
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
        new PerformanceFinding(PerformanceRule::ShiftDrainedQueue, 'src/Queue.php', 0, 1, Versions::of('1.0'), Sha256::from(str_repeat('a', 64)));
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
        $this->assertFalse($blocked->passed);
        $this->assertSame([$finding], $blocked->blocking);

        $accepted = $engine->evaluate(new PerformancePolicy(), [$finding], $this->baseline('KC-PERF-003:src/Queue.php:9:1'));
        $this->assertTrue($accepted->passed);
        $this->assertSame(1, $accepted->accepted);

        $stale = $engine->evaluate(new PerformancePolicy(), [], $this->baseline('KC-PERF-003:src/Queue.php:9:1'));
        $this->assertFalse($stale->passed);
        $this->assertSame(['KC-PERF-003:src/Queue.php:9:1'], $stale->staleBaseline);

        $disabled = $engine->evaluate(PerformanceSettings::policy(['disabled_rules' => ['KC-PERF-003', 'KC-PERF-001']]), [$finding]);
        $this->assertTrue($disabled->passed);
    }

    #[Test]
    public function anEntryOfADisabledRuleStaysWhileItsFindingDoes(): void
    {
        $finding = PerformanceFindingReader::read($this->record());
        $policy = PerformanceSettings::policy(['disabled_rules' => ['KC-PERF-003']]);
        $baseline = $this->baseline('KC-PERF-003:src/Queue.php:9:1');
        $engine = new PerformancePolicyEngine();

        $this->assertTrue($engine->evaluate($policy, [$finding], $baseline)->passed);
        $this->assertSame(['KC-PERF-003:src/Queue.php:9:1'], $engine->evaluate($policy, [], $baseline)->staleBaseline);
    }

    #[Test]
    public function onlyAnEntryOfAFileTheRunJudgedIsStale(): void
    {
        $baseline = $this->baseline(
            'KC-PERF-001:src/Other/Q.php:4:1',
            'KC-PERF-001:src/Otherwise.php:4:1',
            'KC-PERF-001:src/Broken.php:4:1',
            'KC-PERF-001:lib/Gone.php:4:1',
        );
        $engine = new PerformancePolicyEngine();

        $limited = $engine->evaluate(new PerformancePolicy(), [], $baseline, new AuditScope(['src/Other'], ['src/Broken.php']));
        $this->assertSame(['KC-PERF-001:src/Other/Q.php:4:1'], $limited->staleBaseline);

        $file = $engine->evaluate(new PerformancePolicy(), [], $baseline, new AuditScope(['src/Otherwise.php']));
        $this->assertSame(['KC-PERF-001:src/Otherwise.php:4:1'], $file->staleBaseline);

        $root = $engine->evaluate(new PerformancePolicy(), [], $baseline, new AuditScope([''], ['src/Broken.php']));
        $this->assertSame(['KC-PERF-001:lib/Gone.php:4:1', 'KC-PERF-001:src/Other/Q.php:4:1', 'KC-PERF-001:src/Otherwise.php:4:1'], $root->staleBaseline);
        $this->assertFalse($root->passed);
    }

    #[Test]
    public function aScopeJudgesTheFilesUnderItsPathsThatParse(): void
    {
        $this->assertFalse(new AuditScope([])->judges('src/Queue.php'));
        $this->assertTrue(new AuditScope(['src'])->judges('src/a:1.php'));
        $this->assertTrue(new AuditScope(['src/Queue.php'])->judges('src/Queue.php'));
        $this->assertFalse(new AuditScope(['src/Queue'])->judges('src/Queue.php'));
        $this->assertFalse(new AuditScope([''], ['src/Queue.php'])->judges('src/Queue.php'));
    }

    #[Test]
    public function anEntryOfTheBaselineNamesTheFileOfItsFinding(): void
    {
        $entry = AcceptedFinding::tryFrom('KC-PERF-001:src/a:1.php:12:3', 'Small.');

        $this->assertSame('KC-PERF-001:src/a:1.php:12:3', $entry?->key);
        $this->assertSame('src/a:1.php', $entry->subject);
        $this->assertNull(AcceptedFinding::tryFrom('src/Queue.php', 'Small.'));
        $this->assertNull(AcceptedFinding::tryFrom('KC-PERF-001:src/Queue.php:0:1', 'Small.'));
        $this->assertNull(AcceptedFinding::tryFrom('KC-PERF-001:src/Queue.php:1:1', " \n"));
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
            $this->assertEquals($this->baseline('KC-PERF-001:src/A.php:1:1'), PerformancePolicyEngine::loadBaseline($file));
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
    public function aFileThatDoesNotParseLeavesTheAuditIncompleteWhateverItFound(): void
    {
        $finding = PerformanceFindingReader::read($this->record());

        $this->assertSame(CheckOutcome::Passed, $this->audit([])->status());
        $this->assertSame(CheckOutcome::Failed, $this->audit([$finding])->status());
        $this->assertSame(CheckOutcome::Incomplete, $this->audit([$finding], ['src/Broken.php'])->status());
        $this->assertSame([0, 1, 2], array_map(static fn(CheckOutcome $outcome): int => $outcome->exitCode(), CheckOutcome::cases()));
    }

    #[Test]
    public function readsTheReportOfTheScanner(): void
    {
        $scan = AuditScanReader::read($this->report(), 0);

        $this->assertSame(['src'], $scan->scope);
        $this->assertSame(4, $scan->filesScanned);
        $this->assertSame(['src/Broken.php', 'src/Hidden.php'], $scan->parseErrors);
        $this->assertSame(['src/Hidden.php'], $scan->unreadable);
        $this->assertSame(12, $scan->durationMs);
        $this->assertEquals([PerformanceFindingReader::read($this->record())], $scan->findings);
    }

    /** @param array<string, mixed> $changes */
    #[Test]
    #[DataProvider('unusableReports')]
    public function refusesAReportThatLacksWhatTheAuditRestsOn(array $changes): void
    {
        try {
            AuditScanReader::read([...$this->report(), ...$changes], 2);
            self::fail('The report was read.');
        } catch (IncompletePerformanceScanException $refusal) {
            $this->assertSame('The performance scanner did not complete: invalid report.', $refusal->getMessage());
            $this->assertSame(2, $refusal->exitCode);
        }
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function unusableReports(): iterable
    {
        yield 'no scope' => [['scope' => null]];
        yield 'scope with a number' => [['scope' => ['src', 1]]];
        yield 'files as text' => [['files_scanned' => '4']];
        yield 'parse errors by name' => [['parse_errors' => ['src/Broken.php' => 'syntax']]];
        yield 'no list of unreadable files' => [['unreadable' => null]];
        yield 'no duration' => [['duration_ms' => null]];
        yield 'before its findings are read' => [['duration_ms' => null, 'findings' => [['rule' => 'KC-PERF-026']]]];
    }

    #[Test]
    public function theEvidenceIsSealed(): void
    {
        $finding = PerformanceFindingReader::read($this->record());
        $evidence = new PerformanceEvidence(GitRevision::from(str_repeat('a', 40)), $this->audit([$finding, $finding], [], ['KC-PERF-001:src/A.php:1:1']));

        $document = PerformanceEvidenceRecord::fields($evidence);
        $sealed = $document;
        unset($sealed['evidence_sha256']);

        $this->assertSame([
            'schema_version' => '1.0',
            'command' => 'perf:audit',
            'revision' => str_repeat('a', 40),
            'php_version' => PHP_VERSION,
            'status' => 'failed',
            'exit_code' => 1,
            'findings_count' => 1,
            'findings' => [$this->record()],
            'metrics' => [
                'scope' => ['src'],
                'files_scanned' => 4,
                'duration_ms' => 12,
                'accepted_by_baseline' => 3,
                'stale_baseline' => ['KC-PERF-001:src/A.php:1:1'],
                'parse_errors' => [],
            ],
        ], $sealed);
        $this->assertSame(hash('sha256', json_encode($sealed, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES)), $document['evidence_sha256']);
        $this->assertSame('evidence_sha256', array_key_last($document));
    }

    #[Test]
    public function theFindingsExportAsSarif(): void
    {
        $finding = PerformanceFindingReader::read($this->record());

        $sarif = PerformanceSarifRecord::fields($this->audit([$finding, $finding]), '1.7.0');

        $this->assertIsArray($sarif['runs']);
        $rules = $sarif['runs'][0]['tool']['driver']['rules'];
        $this->assertSame(array_column(PerformanceRule::cases(), 'value'), array_column($rules, 'id'));
        $this->assertSame([
            'id' => 'KC-PERF-003',
            'shortDescription' => ['text' => PerformanceRule::ShiftDrainedQueue->summary()],
            'help' => ['text' => PerformanceRule::ShiftDrainedQueue->remedy()],
        ], $rules[2]);
        $this->assertSame([
            '$schema' => 'https://json.schemastore.org/sarif-2.1.0.json',
            'version' => '2.1.0',
            'runs' => [[
                'tool' => ['driver' => [
                    'name' => 'kcode perf:audit',
                    'version' => '1.7.0',
                    'informationUri' => 'https://github.com/KaririCode-PHP/devkit',
                    'rules' => $rules,
                ]],
                'results' => [[
                    'ruleId' => 'KC-PERF-003',
                    'level' => 'error',
                    'message' => ['text' => PerformanceRule::ShiftDrainedQueue->summary() . '. ' . PerformanceRule::ShiftDrainedQueue->remedy()],
                    'partialFingerprints' => ['kcodePerformanceFinding/v1' => $finding->fingerprint()->digits],
                    'locations' => [['physicalLocation' => [
                        'artifactLocation' => ['uri' => 'src/Queue.php'],
                        'region' => ['startLine' => 9],
                    ]]],
                ]],
            ]],
        ], $sarif);
    }

    #[Test]
    public function evidenceOfNoCommitNamesTheRevisionWithZeros(): void
    {
        $this->assertSame(str_repeat('0', 40), PerformanceEvidenceRecord::fields(new PerformanceEvidence(null, $this->audit([])))['revision']);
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

    /** @return array<string, AcceptedFinding> The entries of these keys, each with a reason */
    private function baseline(string ...$keys): array
    {
        $entries = [];
        foreach ($keys as $key) {
            $entry = AcceptedFinding::tryFrom($key, 'Three entries at most.');
            self::assertNotNull($entry);
            $entries[$key] = $entry;
        }

        return $entries;
    }

    /**
     * @param list<PerformanceFinding> $blocking
     * @param list<string>             $parseErrors
     * @param list<string>             $stale
     */
    private function audit(array $blocking, array $parseErrors = [], array $stale = []): AuditOutcome
    {
        return new AuditOutcome(new AuditScan(['src'], 4, $parseErrors, [], 12, $blocking), new AuditEvaluation($blocking, 3, $stale));
    }

    /** @return array<string, mixed> What the scanner prints */
    private function report(): array
    {
        return [
            'schema_version' => '1.0',
            'scope' => ['src'],
            'files_scanned' => 4,
            'parse_errors' => ['src/Broken.php', 'src/Hidden.php'],
            'unreadable' => ['src/Hidden.php'],
            'duration_ms' => 12,
            'findings' => [$this->record()],
        ];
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
