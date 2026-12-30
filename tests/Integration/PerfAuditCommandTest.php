<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Integration;

use KaririCode\Devkit\Command\AbstractPerformanceCommand;
use KaririCode\Devkit\Command\PerfAuditCommand;
use KaririCode\Devkit\Exception\InvalidPerformanceBaselineException;
use KaririCode\Devkit\Exception\InvalidPerformancePolicyException;
use KaririCode\Devkit\Performance\AuditEvaluation;
use KaririCode\Devkit\Performance\AuditOutcome;
use KaririCode\Devkit\Performance\AuditRequest;
use KaririCode\Devkit\Performance\AuditScan;
use KaririCode\Devkit\Performance\AuditScanReader;
use KaririCode\Devkit\Performance\PerformanceEvidence;
use KaririCode\Devkit\Performance\PerformanceEvidenceRecord;
use KaririCode\Devkit\Performance\PerformanceFinding;
use KaririCode\Devkit\Performance\PerformanceFindingRecord;
use KaririCode\Devkit\Performance\PerformancePolicy;
use KaririCode\Devkit\Performance\PerformancePolicyEngine;
use KaririCode\Devkit\Performance\PerformanceRule;
use KaririCode\Devkit\Performance\PerformanceSarifRecord;
use KaririCode\Devkit\Performance\PerformanceSettings;
use KaririCode\Devkit\Tests\Integration\Support\KcodeTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

#[CoversClass(PerfAuditCommand::class)]
#[CoversClass(AbstractPerformanceCommand::class)]
#[CoversClass(AuditEvaluation::class)]
#[CoversClass(AuditOutcome::class)]
#[CoversClass(AuditRequest::class)]
#[CoversClass(AuditScan::class)]
#[CoversClass(AuditScanReader::class)]
#[CoversClass(PerformanceEvidence::class)]
#[CoversClass(PerformanceEvidenceRecord::class)]
#[CoversClass(PerformanceFinding::class)]
#[CoversClass(PerformanceFindingRecord::class)]
#[CoversClass(PerformancePolicy::class)]
#[CoversClass(PerformanceSettings::class)]
#[CoversClass(PerformancePolicyEngine::class)]
#[CoversClass(PerformanceRule::class)]
#[CoversClass(PerformanceSarifRecord::class)]
#[CoversClass(InvalidPerformanceBaselineException::class)]
#[CoversClass(InvalidPerformancePolicyException::class)]
final class PerfAuditCommandTest extends KcodeTestCase
{
    /** @var array<string, string> */
    private array $environment = [];

    protected function setUp(): void
    {
        parent::setUp();
        // The scanner reads nikic/php-parser from .kcode/vendor; the development dependencies hold it.
        mkdir($this->projectRoot . '/.kcode/vendor', 0o700, true);
        file_put_contents($this->projectRoot . '/.kcode/vendor/autoload.php', '<?php require ' . var_export(\dirname(__DIR__, 2) . '/vendor/autoload.php', true) . ';');
        $this->environment = ['KCODE_NO_PROVISION' => '1'];
    }

    #[Test]
    public function reportsEveryVariantOfEachProofWorkloadUnderItsRule(): void
    {
        foreach (PerformanceRule::cases() as $rule) {
            copy($this->proof($rule, 'flagged'), $this->projectRoot . '/src/' . $rule->value . '.php');
        }

        $result = $this->kcode(['perf:audit', '--json'], environment: $this->environment);

        $this->assertSame(1, $result['exitCode'], $result['stderr']);
        $evidence = $this->decode($result['stdout']);
        $this->assertSame('failed', $evidence['status']);
        $this->assertSame(25, $evidence['findings_count']);
        $rules = array_count_values(array_column($evidence['findings'], 'rule'));
        ksort($rules);
        $this->assertSame([
            'KC-PERF-001' => 3, 'KC-PERF-002' => 3, 'KC-PERF-003' => 4, 'KC-PERF-004' => 3,
            'KC-PERF-005' => 3, 'KC-PERF-006' => 3, 'KC-PERF-007' => 3, 'KC-PERF-008' => 3,
        ], $rules);
        $this->assertSame(hash('sha256', (string) file_get_contents(\dirname(__DIR__, 2) . '/resources/quality/perf-audit.php')), $evidence['findings'][0]['provider_sha256']);
        $this->assertSame(8, $evidence['metrics']['files_scanned']);
    }

    #[Test]
    public function passesTheWorkloadsOfTheRemedies(): void
    {
        foreach (PerformanceRule::cases() as $rule) {
            copy($this->proof($rule, 'clean'), $this->projectRoot . '/src/' . $rule->value . '.php');
        }

        $result = $this->kcode(['perf:audit'], environment: $this->environment);

        $this->assertSame(0, $result['exitCode'], $result['stderr']);
        $this->assertStringContainsString('perf:audit passed: 8 file(s)', $result['stdout']);
        $this->assertStringContainsString('0 finding(s), 0 accepted by the baseline', $result['stdout']);
    }

    #[Test]
    public function namesTheRuleAndItsRemedyAndWritesSarif(): void
    {
        $this->writeQueue();

        $result = $this->kcode(['perf:audit', 'src', '--sarif=' . $this->projectRoot . '/perf.sarif'], environment: $this->environment);

        $this->assertSame(1, $result['exitCode'], $result['stderr']);
        $this->assertStringContainsString('src/Queue.php:9 KC-PERF-003: array_shift() renumbers the queue the loop tests on each iteration', $result['stdout']);
        $this->assertStringContainsString('Read the queue through an index that moves forward, or use SplQueue.', $result['stdout']);
        $sarif = $this->decode((string) file_get_contents($this->projectRoot . '/perf.sarif'));
        $this->assertSame('2.1.0', $sarif['version']);
        $this->assertSame(array_map(static fn(PerformanceRule $rule): string => $rule->value, PerformanceRule::cases()), array_column($sarif['runs'][0]['tool']['driver']['rules'], 'id'));
        $this->assertSame('KC-PERF-003', $sarif['runs'][0]['results'][0]['ruleId']);
        $this->assertSame(9, $sarif['runs'][0]['results'][0]['locations'][0]['physicalLocation']['region']['startLine']);
    }

    #[Test]
    public function aBaselineAcceptsAFindingAndFailsWhenAnEntryIsStale(): void
    {
        $this->writeQueue();
        file_put_contents($this->projectRoot . '/accepted.json', json_encode(['KC-PERF-003:src/Queue.php:9:1' => 'The queue holds three entries at most.'], JSON_THROW_ON_ERROR));
        file_put_contents($this->projectRoot . '/devkit.php', "<?php return ['performance' => ['audit_baseline' => 'accepted.json']];\n");

        $accepted = $this->kcode(['perf:audit', '--json'], environment: $this->environment);

        $this->assertSame(0, $accepted['exitCode'], $accepted['stderr']);
        $this->assertSame(1, $this->decode($accepted['stdout'])['metrics']['accepted_by_baseline']);

        file_put_contents($this->projectRoot . '/src/Queue.php', "<?php\n");
        $stale = $this->kcode(['perf:audit'], environment: $this->environment);

        $this->assertSame(1, $stale['exitCode']);
        $this->assertStringContainsString('Stale baseline entry, remove it: KC-PERF-003:src/Queue.php:9:1', $stale['stderr']);
    }

    #[Test]
    public function aRunLimitedToSomePathsJudgesOnlyTheEntriesOfTheirFiles(): void
    {
        $this->writeQueue();
        mkdir($this->projectRoot . '/src/Other');
        file_put_contents($this->projectRoot . '/src/Other/Clean.php', "<?php\n");
        file_put_contents($this->projectRoot . '/accepted.json', json_encode(['KC-PERF-003:src/Queue.php:9:1' => 'The queue holds three entries at most.'], JSON_THROW_ON_ERROR));
        file_put_contents($this->projectRoot . '/devkit.php', "<?php return ['performance' => ['audit_baseline' => 'accepted.json']];\n");

        $limited = $this->kcode(['perf:audit', 'src/Other', '--json'], environment: $this->environment);

        $this->assertSame(0, $limited['exitCode'], $limited['stderr']);
        $evidence = $this->decode($limited['stdout']);
        $this->assertSame(['src/Other'], $evidence['metrics']['scope']);
        $this->assertSame([], $evidence['metrics']['stale_baseline']);

        $this->assertSame(0, $this->kcode(['perf:audit', $this->projectRoot . '/src/Queue.php'], environment: $this->environment)['exitCode']);
    }

    #[Test]
    public function theEntryOfADisabledRuleIsNotStale(): void
    {
        $this->writeQueue();
        file_put_contents($this->projectRoot . '/accepted.json', json_encode(['KC-PERF-003:src/Queue.php:9:1' => 'The queue holds three entries at most.'], JSON_THROW_ON_ERROR));
        file_put_contents($this->projectRoot . '/devkit.php', "<?php return ['performance' => ['audit_baseline' => 'accepted.json', 'disabled_rules' => ['KC-PERF-003']]];\n");

        $result = $this->kcode(['perf:audit'], environment: $this->environment);

        $this->assertSame(0, $result['exitCode'], $result['stderr']);
    }

    #[Test]
    public function reportsAFileWhoseNameHoldsSpacesAndLetters(): void
    {
        $this->writeQueue();
        rename($this->projectRoot . '/src/Queue.php', $this->projectRoot . '/src/Fila de espera é.php');

        $result = $this->kcode(['perf:audit', '--sarif=' . $this->projectRoot . '/perf.sarif'], environment: $this->environment);

        $this->assertSame(1, $result['exitCode'], $result['stderr']);
        $this->assertStringContainsString('src/Fila de espera é.php:9 KC-PERF-003', $result['stdout']);
        $sarif = $this->decode((string) file_get_contents($this->projectRoot . '/perf.sarif'));
        $this->assertSame('src/Fila%20de%20espera%20%C3%A9.php', $sarif['runs'][0]['results'][0]['locations'][0]['physicalLocation']['artifactLocation']['uri']);
    }

    #[Test]
    public function aFileWhoseNameHoldsAControlCharacterIsNotReadAndShownEscaped(): void
    {
        $this->writeQueue();
        // An escape sequence that sets the title of the terminal, which a raw file name would send to it.
        rename($this->projectRoot . '/src/Queue.php', $this->projectRoot . "/src/\e]0;title\x07Queue.php");

        $result = $this->kcode(['perf:audit'], environment: $this->environment);

        $this->assertSame(2, $result['exitCode']);
        $this->assertStringContainsString('Does not parse: src/\u001b]0;title\u0007Queue.php', $result['stderr']);
        $this->assertStringNotContainsString("\e]0;", $result['stdout'] . $result['stderr']);
    }

    #[Test]
    public function aListBuiltAgainOnEachIterationIsNotReported(): void
    {
        file_put_contents($this->projectRoot . '/src/Groups.php', <<<'PHP'
            <?php

            function hits(array $groups, string $needle): int
            {
                $hits = 0;
                foreach ($groups as $group) {
                    $list = [];
                    foreach ($group as $candidate) {
                        $list[] = $candidate;
                    }
                    if (in_array($needle, $list, true)) {
                        ++$hits;
                    }
                }

                return $hits;
            }

            function unique(array $values): array
            {
                $list = [];
                foreach ($values as $value) {
                    if (! in_array($value, $list, true)) {
                        $list[] = $value;
                    }
                    $list = array_values($list);
                }

                return $list;
            }

            PHP);

        $result = $this->kcode(['perf:audit', '--json'], environment: $this->environment);

        $this->assertSame(1, $result['exitCode'], $result['stderr']);
        $findings = $this->decode($result['stdout'])['findings'];
        $this->assertSame([['KC-PERF-001', 23]], array_map(static fn(array $finding): array => [$finding['rule'], $finding['line']], $findings));
    }

    #[Test]
    public function anArrayBuiltAgainOnEachIterationIsNotReportedUnderTheRulesOfAKeptArray(): void
    {
        file_put_contents($this->projectRoot . '/src/Batches.php', <<<'PHP'
            <?php

            function batches(array $rows, array $seen): array
            {
                $batches = [];
                foreach ($rows as $row) {
                    $batch = [];
                    array_unshift($batch, $row);
                    array_splice($batch, 0, 1);
                    $batch = [...$batch, $row];
                    $batch = $batch + ['row' => $row];
                    $seen += [$row => true];
                    $batches[] = $batch;
                }
                if (in_array('row', array_keys($seen), true)) {
                    $batches[] = [];
                }

                return $batches;
            }

            PHP);

        $result = $this->kcode(['perf:audit', '--json'], environment: $this->environment);

        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertSame([], $this->decode($result['stdout'])['findings']);
    }

    #[Test]
    public function reportsOnlyTheCallsTheProofsMeasure(): void
    {
        file_put_contents($this->projectRoot . '/src/Calls.php', <<<'PHP'
            <?php

            function calls(array $queue, array $map, array $items): int
            {
                $hits = 0;
                while ([] !== $queue) {
                    array_splice($queue, 0, 1);
                    array_splice($queue, offset: 0, length: 1);
                    $items = [$hits, ...$items];
                    if (in_array($hits, array_keys($map))) {
                        ++$hits;
                    }
                    if (in_array(haystack: array_keys($map), needle: $hits)) {
                        ++$hits;
                    }
                }

                return $hits + count($items);
            }

            PHP);

        $result = $this->kcode(['perf:audit', '--json'], environment: $this->environment);

        $this->assertSame(1, $result['exitCode'], $result['stderr']);
        $findings = $this->decode($result['stdout'])['findings'];
        $this->assertSame(
            [['KC-PERF-006', 7], ['KC-PERF-007', 9], ['KC-PERF-005', 10]],
            array_map(static fn(array $finding): array => [$finding['rule'], $finding['line']], $findings),
        );
    }

    #[Test]
    public function aDisabledRuleReportsNothing(): void
    {
        $this->writeQueue();
        file_put_contents($this->projectRoot . '/devkit.php', "<?php return ['performance' => ['disabled_rules' => ['KC-PERF-003']]];\n");

        $this->assertSame(0, $this->kcode(['perf:audit'], environment: $this->environment)['exitCode']);
    }

    #[Test]
    public function aFileThatDoesNotParseLeavesTheAuditIncomplete(): void
    {
        file_put_contents($this->projectRoot . '/src/Broken.php', "<?php\nfunction (\n");

        $result = $this->kcode(['perf:audit', '--json'], environment: $this->environment);

        $this->assertSame(2, $result['exitCode']);
        $evidence = $this->decode($result['stdout']);
        $this->assertSame('incomplete', $evidence['status']);
        $this->assertSame(['src/Broken.php'], $evidence['metrics']['parse_errors']);
    }

    #[Test]
    public function aFileThatCannotBeReadLeavesTheAuditIncomplete(): void
    {
        if (0 === posix_getuid()) {
            $this->markTestSkipped('The superuser reads every file.');
        }
        $this->writeQueue();
        chmod($this->projectRoot . '/src/Queue.php', 0o000);

        $result = $this->kcode(['perf:audit'], environment: $this->environment);

        $this->assertSame(2, $result['exitCode'], $result['stdout']);
        $this->assertStringContainsString('perf:audit incomplete:', $result['stdout']);
        $this->assertStringContainsString('Cannot read: src/Queue.php', $result['stderr']);
        $this->assertStringNotContainsString('Does not parse', $result['stderr']);
    }

    /**
     * @param list<string> $arguments
     */
    #[Test]
    #[DataProvider('refusals')]
    public function refusesWhatItCannotRunWithExitTwo(array $arguments, string $devkit, string $message): void
    {
        if ('' !== $devkit) {
            file_put_contents($this->projectRoot . '/devkit.php', $devkit);
        }

        $result = $this->kcode(['perf:audit', ...$arguments], environment: $this->environment);

        $this->assertSame(2, $result['exitCode'], $result['stdout']);
        $this->assertStringContainsString($message, $result['stderr']);
    }

    /** @return iterable<string, array{list<string>, string, string}> */
    public static function refusals(): iterable
    {
        yield 'unknown option' => [['--tier=all'], '', 'Usage: kcode perf:audit'];
        yield 'repeated option' => [['--baseline=a.json', '--baseline=b.json'], '', 'Usage: kcode perf:audit'];
        yield 'SARIF in a missing directory' => [['--sarif=/missing/directory/perf.sarif'], '', 'Usage: kcode perf:audit'];
        yield 'missing path' => [['missing'], '', 'no such path: missing'];
        yield 'path outside the project' => [['/'], '', 'outside the project root: /'];
        yield 'missing baseline' => [['--baseline=missing.json'], '', 'Cannot read the performance baseline'];
        yield 'baseline without reasons' => [['--baseline=composer.json'], '', 'JSON object of finding keys (rule:file:line:occurrence) and non-empty reasons'];
        yield 'unknown setting' => [[], "<?php return ['performance' => ['tiers' => ['advisory']]];\n", 'performance: unknown setting tiers'];
        yield 'unknown rule' => [[], "<?php return ['performance' => ['disabled_rules' => ['KC-PERF-026']]];\n", 'unknown rule KC-PERF-026'];
    }

    #[Test]
    public function needsTheToolchain(): void
    {
        unlink($this->projectRoot . '/.kcode/vendor/autoload.php');

        $result = $this->kcode(['perf:audit'], environment: $this->environment);

        $this->assertSame(2, $result['exitCode']);
        $this->assertStringContainsString('run kcode init first', $result['stderr']);
    }

    /** 1 would say that the command ran and found something. */
    #[Test]
    public function endsWithTwoWhenNothingWasMeasured(): void
    {
        $composer = \dirname($this->projectRoot) . '/bin/composer-that-fails';
        file_put_contents($composer, "#!/bin/sh\nexit 3\n");
        chmod($composer, 0o755);

        $result = $this->kcode(['perf:audit'], environment: ['COMPOSER_BINARY' => $composer]);

        $this->assertSame([2, "✗ Toolchain preparation failed (exit 3).\n"], [$result['exitCode'], $result['stderr']]);

        file_put_contents($this->projectRoot . '/composer.json', '{');
        foreach ([['perf:audit'], ['perf:cachegrind'], ['perf:profile', 'workload.php']] as $arguments) {
            $result = $this->kcode($arguments, environment: $this->environment);

            $this->assertSame(
                [2, '', "✗ The composer.json in \"{$this->projectRoot}\" is not valid JSON. Fix the file and run again.\n"],
                [$result['exitCode'], $result['stdout'], $result['stderr']],
                $arguments[0],
            );
        }
    }

    private function writeQueue(): void
    {
        file_put_contents($this->projectRoot . '/src/Queue.php', <<<'PHP'
            <?php

            declare(strict_types=1);

            function drain(array $queue): void
            {
                $sum = 0;
                while ([] !== $queue) {
                    $sum += array_shift($queue);
                }
            }

            PHP);
    }

    private function proof(PerformanceRule $rule, string $form): string
    {
        return __DIR__ . '/../Fixtures/performance/' . $rule->value . '/' . $form . '.php';
    }

    /** @return array<string, mixed> */
    private function decode(string $json): array
    {
        $decoded = json_decode($json, true, 64, JSON_THROW_ON_ERROR);
        $this->assertIsArray($decoded);

        return $decoded;
    }
}
