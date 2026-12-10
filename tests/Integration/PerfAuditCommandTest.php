<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Integration;

use KaririCode\Devkit\Command\AbstractPerformanceCommand;
use KaririCode\Devkit\Command\PerfAuditCommand;
use KaririCode\Devkit\Performance\PerformanceEvidence;
use KaririCode\Devkit\Performance\PerformanceFinding;
use KaririCode\Devkit\Performance\PerformancePolicy;
use KaririCode\Devkit\Performance\PerformancePolicyEngine;
use KaririCode\Devkit\Performance\PerformanceRule;
use KaririCode\Devkit\Tests\Integration\Support\KcodeTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

#[CoversClass(PerfAuditCommand::class)]
#[CoversClass(AbstractPerformanceCommand::class)]
#[CoversClass(PerformanceEvidence::class)]
#[CoversClass(PerformanceFinding::class)]
#[CoversClass(PerformancePolicy::class)]
#[CoversClass(PerformancePolicyEngine::class)]
#[CoversClass(PerformanceRule::class)]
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
        $this->assertSame(10, $evidence['findings_count']);
        $rules = array_count_values(array_column($evidence['findings'], 'rule'));
        $this->assertSame(['KC-PERF-001' => 3, 'KC-PERF-002' => 3, 'KC-PERF-003' => 4], $rules);
        $this->assertSame(hash('sha256', (string) file_get_contents(\dirname(__DIR__, 2) . '/resources/quality/perf-audit.php')), $evidence['findings'][0]['provider_sha256']);
        $this->assertSame(3, $evidence['metrics']['files_scanned']);
    }

    #[Test]
    public function passesTheWorkloadsOfTheRemedies(): void
    {
        foreach (PerformanceRule::cases() as $rule) {
            copy($this->proof($rule, 'clean'), $this->projectRoot . '/src/' . $rule->value . '.php');
        }

        $result = $this->kcode(['perf:audit'], environment: $this->environment);

        $this->assertSame(0, $result['exitCode'], $result['stderr']);
        $this->assertStringContainsString('perf:audit passed: 3 file(s)', $result['stdout']);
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
        $this->assertSame(['KC-PERF-001', 'KC-PERF-002', 'KC-PERF-003'], array_column($sarif['runs'][0]['tool']['driver']['rules'], 'id'));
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
        yield 'missing baseline' => [['--baseline=missing.json'], '', 'Cannot read the performance baseline'];
        yield 'baseline without reasons' => [['--baseline=composer.json'], '', 'JSON object of finding keys and non-empty reasons'];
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
