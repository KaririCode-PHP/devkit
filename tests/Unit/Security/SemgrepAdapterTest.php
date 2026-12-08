<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Security;

use InvalidArgumentException;
use JsonException;
use KaririCode\Devkit\Security\BoundedResult;
use KaririCode\Devkit\Security\ExecutionOutcome;
use KaririCode\Devkit\Security\SemgrepAdapter;
use KaririCode\Devkit\Security\SourceScope;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Report shapes are the ones a real Semgrep 1.188.0 printed for `semgrep scan --json`. */
#[CoversClass(SemgrepAdapter::class)]
final class SemgrepAdapterTest extends TestCase
{
    private string $root = '';
    private string $workspace = '';

    #[Override]
    protected function setUp(): void
    {
        $base = sys_get_temp_dir() . '/kcode-semgrep-adapter-' . bin2hex(random_bytes(6));
        $this->root = $base . '/project';
        $this->workspace = $base . '/workspace';
        mkdir($this->root . '/src/Http', 0o700, true);
        mkdir($this->workspace, 0o700);
        file_put_contents($this->root . '/src/Page.php', '<?php');
        file_put_contents($this->root . '/src/Http/Client.php', '<?php');
    }

    #[Override]
    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg(\dirname($this->root)));
    }

    #[Test]
    public function supportsStableOneDotReleasesFromItsMinimum(): void
    {
        foreach (['1.188.0', '1.188.1', '1.200.0', '1.1000.2'] as $version) {
            $this->assertTrue(SemgrepAdapter::supports($version), $version);
        }
        foreach (['1.187.9', '1.100.0', '0.120.0', '2.0.0', '1.188', '1.188.0rc1', ''] as $version) {
            $this->assertFalse(SemgrepAdapter::supports($version), $version);
        }
        $this->expectException(InvalidArgumentException::class);
        new SemgrepAdapter('1.187.0', str_repeat('a', 64), new SourceScope($this->root, ['src']), $this->workspace);
    }

    #[Test]
    public function scansEverySourceFileByNameWithTheShippedRules(): void
    {
        $adapter = $this->adapter();

        $this->assertSame('semgrep', $adapter->id());
        $this->assertNull($adapter->refusal());
        $this->assertSame([
            'scan', '--json', '--quiet', '--error', '--metrics=off', '--disable-version-check', '--no-rewrite-rule-ids',
            '--disable-nosem', '--no-git-ignore', '--max-target-bytes=0', '--config=' . $this->workspace . '/semgrep-php.yaml',
            'src/Http/Client.php', 'src/Page.php',
        ], $adapter->arguments());
        $this->assertFileEquals(SemgrepAdapter::RULES, $this->workspace . '/semgrep-php.yaml');
    }

    #[Test]
    public function shipsRulesWithStableIdentifiers(): void
    {
        preg_match_all('/^  - id: (\S+)$/m', (string) file_get_contents(SemgrepAdapter::RULES), $matches);

        $this->assertSame([
            'kcode.php.tls-verification-disabled', 'kcode.php.unserialize-without-allowed-classes', 'kcode.php.eval-of-dynamic-code',
            'kcode.php.weak-password-hash', 'kcode.php.predictable-token', 'kcode.php.ecb-cipher-mode',
            'kcode.php.xml-external-entities-enabled', 'kcode.php.sql-built-by-concatenation',
        ], $matches[1]);
    }

    #[Test]
    public function refusesAScopeItCannotScanInOneRun(): void
    {
        $missing = new SemgrepAdapter('1.188.0', str_repeat('a', 64), new SourceScope($this->root, ['missing']), $this->workspace);
        $this->assertStringContainsString('A declared source directory is missing', (string) $missing->refusal());

        $directory = $this->root . '/src/' . str_repeat('d', 200);
        mkdir($directory);
        for ($index = 0; $index < 4_700; ++$index) {
            touch($directory . '/' . $index . '.php');
        }
        $adapter = $this->adapter();
        $this->assertSame('The declared source directories hold more PHP files than one Semgrep run can be given.', $adapter->refusal());
        $this->expectException(InvalidArgumentException::class);
        $adapter->arguments();
    }

    #[Test]
    public function doesNotRunWithoutAWorkspace(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new SemgrepAdapter('1.188.0', str_repeat('a', 64), new SourceScope($this->root, ['src']), $this->workspace . '/missing')->arguments();
    }

    #[Test]
    public function reportsNoFindingForACleanScan(): void
    {
        $this->assertSame([], $this->adapter()->normalize(new BoundedResult(ExecutionOutcome::Completed, 0, json_encode(self::report([]), JSON_THROW_ON_ERROR), '')));
    }

    #[Test]
    public function keepsRuleLocationAndClassificationOnly(): void
    {
        $results = [
            self::match('kcode.php.sql-built-by-concatenation', 'src/Page.php', 13, 'MEDIUM', ['cwe' => 'CWE-89: SQL Injection', 'confidence' => 'LOW']),
            self::match('kcode.php.eval-of-dynamic-code', 'src/Http/Client.php', 5, 'HIGH', ['cwe' => ['CWE-95: Eval Injection', 'CWE-94'], 'confidence' => 'MEDIUM']),
            self::match('kcode.php.eval-of-dynamic-code', 'src/Http/Client.php', 5, 'HIGH', ['cwe' => ['CWE-95: Eval Injection', 'CWE-94'], 'confidence' => 'MEDIUM']),
        ];
        $findings = $this->adapter()->normalize(new BoundedResult(ExecutionOutcome::Completed, 1, json_encode(self::report($results), JSON_THROW_ON_ERROR), ''));

        $this->assertCount(2, $findings);
        $this->assertSame([
            'category' => 'sast', 'confidence' => 'low', 'cve' => null, 'cvss_tenths' => null, 'cvss_vector' => null, 'cwe' => 'CWE-89',
            'line' => 13, 'occurrence' => '13:9-13:40', 'provider' => 'semgrep', 'provider_sha256' => str_repeat('a', 64),
            'provider_version' => '1.188.0', 'rule' => 'kcode.php.sql-built-by-concatenation', 'schema_version' => '1.0', 'severity' => 'medium',
            'subject' => 'src/Page.php', 'subject_kind' => 'source',
        ], $findings[0]->toArray());
        $this->assertSame(['src/Http/Client.php', 'high', 'medium', 'CWE-95'], [$findings[1]->toArray()['subject'], $findings[1]->toArray()['severity'], $findings[1]->toArray()['confidence'], $findings[1]->toArray()['cwe']]);
        $this->assertStringNotContainsString('canary', $findings[0]->canonicalJson() . $findings[1]->canonicalJson());
    }

    /** @param array<string, mixed>|null $metadata */
    #[Test]
    #[DataProvider('classifications')]
    public function mapsSeverityConfidenceAndWeakness(mixed $severity, ?array $metadata, string $expectedSeverity, string $expectedConfidence, ?string $expectedWeakness): void
    {
        $match = self::match('kcode.php.rule', 'src/Page.php', 1, $severity, $metadata);
        $record = $this->adapter()->normalize(new BoundedResult(ExecutionOutcome::Completed, 1, json_encode(self::report([$match]), JSON_THROW_ON_ERROR), ''))[0]->toArray();

        $this->assertSame([$expectedSeverity, $expectedConfidence, $expectedWeakness], [$record['severity'], $record['confidence'], $record['cwe']]);
    }

    /** @return iterable<string, array{mixed, array<string, mixed>|null, string, string, ?string}> */
    public static function classifications(): iterable
    {
        yield 'critical' => ['CRITICAL', ['confidence' => 'HIGH', 'cwe' => 'CWE-78'], 'critical', 'high', 'CWE-78'];
        yield 'legacy error level' => ['ERROR', [], 'high', 'unknown', null];
        yield 'legacy warning level' => ['WARNING', null, 'medium', 'unknown', null];
        yield 'low' => ['LOW', ['confidence' => 'LOW'], 'low', 'low', null];
        yield 'info' => ['INFO', ['confidence' => 'medium'], 'info', 'unknown', null];
        yield 'severity not graded' => ['EXPERIMENT', ['cwe' => 'see CWE-79'], 'unknown', 'unknown', null];
        yield 'severity missing' => [null, ['cwe' => [], 'confidence' => 3], 'unknown', 'unknown', null];
        yield 'weakness with a zero number' => ['HIGH', ['cwe' => 'CWE-0: none'], 'high', 'unknown', null];
        yield 'weakness followed by text' => ['HIGH', ['cwe' => 'CWE-611'], 'high', 'unknown', 'CWE-611'];
        yield 'weakness list that does not start with text' => ['HIGH', ['cwe' => [611]], 'high', 'unknown', null];
    }

    /** @param array<string, mixed>|list<mixed>|string $report */
    #[Test]
    #[DataProvider('inadmissibleResults')]
    public function rejectsAResultItCannotTrust(ExecutionOutcome $outcome, ?int $exitCode, array|string $report, string $stderr): void
    {
        $rejected = false;

        try {
            $this->adapter()->normalize(new BoundedResult($outcome, $exitCode, \is_string($report) ? $report : json_encode($report, JSON_THROW_ON_ERROR), $stderr));
        } catch (InvalidArgumentException|JsonException) {
            $rejected = true;
        }

        $this->assertTrue($rejected);
    }

    /** @return iterable<string, array{ExecutionOutcome, ?int, array<string, mixed>|list<mixed>|string, string}> */
    public static function inadmissibleResults(): iterable
    {
        $match = self::match('kcode.php.eval-of-dynamic-code', 'src/Page.php', 5, 'HIGH', []);
        $found = self::report([$match]);

        yield 'timeout' => [ExecutionOutcome::Timeout, null, '', ''];
        yield 'fatal error' => [ExecutionOutcome::Completed, 2, self::report([]), ''];
        yield 'missing configuration' => [ExecutionOutcome::Completed, 7, self::report([]), ''];
        yield 'diagnostic on the error stream' => [ExecutionOutcome::Completed, 0, self::report([]), 'stderr-canary'];
        yield 'findings with a success status' => [ExecutionOutcome::Completed, 0, $found, ''];
        yield 'no finding with the finding status' => [ExecutionOutcome::Completed, 1, self::report([]), ''];
        yield 'report cut short' => [ExecutionOutcome::Completed, 1, '{"version":"1.188.0","results":[', ''];
        yield 'report is a list' => [ExecutionOutcome::Completed, 0, [], ''];
        yield 'another version' => [ExecutionOutcome::Completed, 0, ['version' => '1.187.0'] + self::report([]), ''];
        yield 'version missing' => [ExecutionOutcome::Completed, 0, array_diff_key(self::report([]), ['version' => true]), ''];
        yield 'syntax error in a target' => [ExecutionOutcome::Completed, 0, ['errors' => [['code' => 3, 'level' => 'warn', 'type' => 'Syntax error', 'message' => 'error-canary']]] + self::report([]), ''];
        yield 'errors missing' => [ExecutionOutcome::Completed, 0, array_diff_key(self::report([]), ['errors' => true]), ''];
        yield 'skipped rule' => [ExecutionOutcome::Completed, 0, ['skipped_rules' => [['rule_id' => 'kcode.php.rule']]] + self::report([]), ''];
        yield 'results missing' => [ExecutionOutcome::Completed, 0, array_diff_key(self::report([]), ['results' => true]), ''];
        yield 'results is a map' => [ExecutionOutcome::Completed, 1, ['results' => ['first' => $match]] + self::report([]), ''];
        yield 'scanned paths missing' => [ExecutionOutcome::Completed, 0, array_diff_key(self::report([]), ['paths' => true]), ''];
        yield 'scanned paths is not a list of names' => [ExecutionOutcome::Completed, 0, ['paths' => ['scanned' => [['src/Page.php']]]] + self::report([]), ''];
        yield 'source file not scanned' => [ExecutionOutcome::Completed, 0, ['paths' => ['scanned' => ['src/Page.php']]] + self::report([]), ''];
        yield 'no file scanned' => [ExecutionOutcome::Completed, 0, ['paths' => ['scanned' => []]] + self::report([]), ''];
        yield 'finding is not an object' => [ExecutionOutcome::Completed, 1, self::report(['kcode.php.rule']), ''];
        yield 'finding outside the scope' => [ExecutionOutcome::Completed, 1, self::report([['path' => 'vendor/a.php'] + $match]), ''];
        yield 'finding without a rule' => [ExecutionOutcome::Completed, 1, self::report([array_diff_key($match, ['check_id' => true])]), ''];
        yield 'finding with an unsupported rule name' => [ExecutionOutcome::Completed, 1, self::report([['check_id' => 'rule with spaces'] + $match]), ''];
        yield 'finding without a start' => [ExecutionOutcome::Completed, 1, self::report([array_diff_key($match, ['start' => true])]), ''];
        yield 'finding without details' => [ExecutionOutcome::Completed, 1, self::report([array_diff_key($match, ['extra' => true])]), ''];
        yield 'finding at line zero' => [ExecutionOutcome::Completed, 1, self::report([['start' => ['line' => 0, 'col' => 1]] + $match]), ''];
        yield 'finding without an end column' => [ExecutionOutcome::Completed, 1, self::report([['end' => ['line' => 5]] + $match]), ''];
    }

    private function adapter(): SemgrepAdapter
    {
        return new SemgrepAdapter('1.188.0', str_repeat('a', 64), new SourceScope($this->root, ['src']), $this->workspace);
    }

    /**
     * @param list<mixed> $results
     * @return array<string, mixed>
     */
    private static function report(array $results): array
    {
        return [
            'version' => '1.188.0', 'results' => $results, 'errors' => [], 'paths' => ['scanned' => ['src/Http/Client.php', 'src/Page.php']],
            'skipped_rules' => [], 'time' => ['rules' => []], 'engine_requested' => 'OSS', 'profiling_results' => [],
        ];
    }

    /**
     * @param array<string, mixed>|null $metadata
     * @return array<string, mixed>
     */
    private static function match(string $rule, string $path, int $line, mixed $severity, ?array $metadata): array
    {
        $extra = ['message' => 'message-canary', 'fingerprint' => 'requires login', 'lines' => 'lines-canary', 'engine_kind' => 'OSS'];
        if (null !== $severity) {
            $extra['severity'] = $severity;
        }
        if (null !== $metadata) {
            $extra['metadata'] = [] === $metadata ? new \stdClass() : $metadata;
        }

        return [
            'check_id' => $rule, 'path' => $path, 'start' => ['line' => $line, 'col' => 9, 'offset' => 70],
            'end' => ['line' => $line, 'col' => 40, 'offset' => 101], 'extra' => $extra,
        ];
    }
}
