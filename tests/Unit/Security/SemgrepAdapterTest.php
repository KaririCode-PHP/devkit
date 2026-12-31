<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Security;

use InvalidArgumentException;
use JsonException;
use KaririCode\Contract\Exception\Configuration;
use KaririCode\Contract\Exception\Runtime;
use KaririCode\Devkit\Exception\InvalidSecurityFindingException;
use KaririCode\Devkit\Exception\SemgrepIncompleteScanException;
use KaririCode\Devkit\Exception\SemgrepInvalidReportException;
use KaririCode\Devkit\Exception\SemgrepUnauditableScopeException;
use KaririCode\Devkit\Exception\SemgrepUnsupportedVersionException;
use KaririCode\Devkit\Security\BoundedResult;
use KaririCode\Devkit\Security\ConfigurationScope;
use KaririCode\Devkit\Security\ExecutionOutcome;
use KaririCode\Devkit\Security\RuleEngine;
use KaririCode\Devkit\Security\SecurityFindingRecord;
use KaririCode\Devkit\Security\SemgrepAdapter;
use KaririCode\Devkit\Security\SourceScope;
use KaririCode\Devkit\ValueObject\Sha256;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Report shapes are the ones a real Semgrep 1.188.0 printed for `semgrep scan --json`. */
#[CoversClass(SemgrepIncompleteScanException::class)]
#[CoversClass(SemgrepInvalidReportException::class)]
#[CoversClass(SemgrepUnauditableScopeException::class)]
#[CoversClass(SemgrepUnsupportedVersionException::class)]
#[CoversClass(SemgrepAdapter::class)]
#[CoversClass(RuleEngine::class)]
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
        $this->root = (string) realpath($this->root);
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
        $this->expectException(SemgrepUnsupportedVersionException::class);
        new SemgrepAdapter('1.187.0', Sha256::from(str_repeat('a', 64)), new SourceScope($this->root, ['src']), $this->workspace);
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
    public function scansEveryConfigurationFileByNameWithTheConfigurationRules(): void
    {
        $adapter = $this->configurationAdapter();

        $this->assertSame('semgrep-config', $adapter->id());
        $this->assertNull($adapter->refusal());
        $this->assertSame([
            'scan', '--json', '--quiet', '--error', '--metrics=off', '--disable-version-check', '--no-rewrite-rule-ids',
            '--disable-nosem', '--no-git-ignore', '--max-target-bytes=0', '--scan-unknown-extensions',
            '--config=' . $this->workspace . '/semgrep-config.yaml', '.github/workflows/ci.yml', 'Dockerfile', 'composer.json', 'docker/php.ini',
        ], $adapter->arguments());
        $this->assertFileEquals(SemgrepAdapter::CONFIGURATION_RULES, $this->workspace . '/semgrep-config.yaml');
        $this->assertFileDoesNotExist($this->workspace . '/semgrep-php.yaml');
    }

    #[Test]
    public function shipsConfigurationRulesWithStableIdentifiers(): void
    {
        $rules = (string) file_get_contents(SemgrepAdapter::CONFIGURATION_RULES);
        preg_match_all('/^  - id: (\S+)$/m', $rules, $matches);

        $this->assertSame([
            'kcode.config.github-actions.untrusted-context-in-run', 'kcode.config.github-actions.pull-request-target-checkout',
            'kcode.config.github-actions.action-not-pinned', 'kcode.config.github-actions.write-all-permissions',
            'kcode.config.dockerfile.remote-script-piped-to-interpreter', 'kcode.config.dockerfile.base-image-untagged-or-latest',
            'kcode.config.dockerfile.last-user-is-root', 'kcode.config.php-ini.allow-url-include-enabled',
            'kcode.config.php-ini.session-id-in-url', 'kcode.config.php-ini.display-errors-enabled',
            'kcode.config.composer.insecure-transport', 'kcode.config.composer.all-plugins-allowed',
        ], $matches[1]);
        preg_match_all('/^  - id: (\S+)$/m', (string) file_get_contents(SemgrepAdapter::RULES), $source);
        $this->assertSame([], array_intersect($matches[1], $source[1]));
        $this->assertSame($matches[1], array_values(array_unique($matches[1])));
    }

    /** The scope names a file to Semgrep; a rule has to read it, or Semgrep leaves it out and the scan is incomplete. */
    #[Test]
    public function readsInEveryConfigurationRuleTheFilesTheScopeSelects(): void
    {
        preg_match_all('/^    paths:\n      include: (\[.*\])$/m', (string) file_get_contents(SemgrepAdapter::CONFIGURATION_RULES), $matches);
        $selections = array_count_values($matches[1]);

        $this->assertSame([
            '["/.github/workflows/*.yml", "/.github/workflows/*.yaml"]' => 4,
            '["Dockerfile", "Dockerfile.*", "dockerfile", "*.dockerfile", "*.Dockerfile", "Containerfile", "Containerfile.*"]' => 3,
            '["*.ini"]' => 3,
            '["/composer.json"]' => 2,
        ], $selections);
    }

    #[Test]
    public function refusesAScopeItCannotScanInOneRun(): void
    {
        $missing = new SemgrepAdapter('1.188.0', Sha256::from(str_repeat('a', 64)), new SourceScope($this->root, ['missing']), $this->workspace);
        $this->assertStringContainsString('A declared source directory is missing', (string) $missing->refusal());

        $directory = $this->root . '/src/' . str_repeat('d', 200);
        mkdir($directory);
        for ($index = 0; $index < 4_700; ++$index) {
            touch($directory . '/' . $index . '.php');
        }
        $adapter = $this->adapter();
        $this->assertSame('The declared source directories hold more PHP files than one Semgrep run can be given.', $adapter->refusal());
        $this->expectException(SemgrepUnauditableScopeException::class);
        $adapter->arguments();
    }

    #[Test]
    public function refusesAConfigurationScopeItCannotScanInOneRun(): void
    {
        mkdir($this->root . '/docker files');
        file_put_contents($this->root . '/docker files/Dockerfile', '');
        $this->assertStringContainsString('A configuration file has a name outside', (string) $this->configurationAdapter()->refusal());
        unlink($this->root . '/docker files/Dockerfile');

        $directory = $this->root . '/' . str_repeat('d', 200);
        mkdir($directory);
        for ($index = 0; $index < 4_800; ++$index) {
            touch($directory . '/' . $index . '.ini');
        }
        $adapter = $this->configurationAdapter();
        $this->assertSame('The project holds more configuration files than one Semgrep run can be given.', $adapter->refusal());
        $this->expectException(SemgrepUnauditableScopeException::class);
        $adapter->arguments();
    }

    #[Test]
    public function doesNotRunWithoutAWorkspace(): void
    {
        $this->expectException(SemgrepUnauditableScopeException::class);
        new SemgrepAdapter('1.188.0', Sha256::from(str_repeat('a', 64)), new SourceScope($this->root, ['src']), $this->workspace . '/missing')->arguments();
    }

    #[Test]
    public function reportsNoFindingForACleanScan(): void
    {
        $this->assertSame([], $this->adapter()->normalize(new BoundedResult(ExecutionOutcome::Completed, 0, json_encode(self::report([]), JSON_THROW_ON_ERROR), '')));
        $this->assertSame([], $this->adapter()->normalize(new BoundedResult(ExecutionOutcome::Completed, 0, json_encode(self::report([]), JSON_THROW_ON_ERROR), " \n")));
    }

    #[Test]
    public function readsAReportWithoutSkippedRulesAsSkippingNone(): void
    {
        $report = self::report([]);
        unset($report['skipped_rules']);

        $this->assertSame([], $this->adapter()->normalize(new BoundedResult(ExecutionOutcome::Completed, 0, json_encode($report, JSON_THROW_ON_ERROR), '')));
    }

    #[Test]
    public function refusesAReportWhenTheScopeHoldsNoFile(): void
    {
        mkdir($this->root . '/empty');
        $adapter = new SemgrepAdapter('1.188.0', Sha256::from(str_repeat('a', 64)), new SourceScope($this->root, ['empty']), $this->workspace);

        $this->expectException(SemgrepInvalidReportException::class);
        $this->expectExceptionMessage('Semgrep did not scan every file in scope, or its exit status contradicts its report.');
        $adapter->normalize(new BoundedResult(ExecutionOutcome::Completed, 0, json_encode(['paths' => ['scanned' => []]] + self::report([]), JSON_THROW_ON_ERROR), ''));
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
        ], SecurityFindingRecord::fields($findings[0]));
        $this->assertSame(['src/Http/Client.php', 'high', 'medium', 'CWE-95'], [SecurityFindingRecord::fields($findings[1])['subject'], SecurityFindingRecord::fields($findings[1])['severity'], SecurityFindingRecord::fields($findings[1])['confidence'], SecurityFindingRecord::fields($findings[1])['cwe']]);
        $this->assertStringNotContainsString('canary', SecurityFindingRecord::canonicalJson($findings[0]) . SecurityFindingRecord::canonicalJson($findings[1]));
    }

    #[Test]
    public function reportsConfigurationFindingsUnderTheirOwnProviderAndCategory(): void
    {
        $scanned = ['paths' => ['scanned' => ['.github/workflows/ci.yml', 'Dockerfile', 'composer.json', 'docker/php.ini']]];
        $results = [
            self::match('kcode.config.github-actions.untrusted-context-in-run', '.github/workflows/ci.yml', 12, 'HIGH', ['cwe' => 'CWE-78: Improper Neutralization', 'confidence' => 'HIGH']),
            self::match('kcode.config.php-ini.display-errors-enabled', 'docker/php.ini', 2, 'LOW', ['cwe' => 'CWE-209: Generation of Error Message', 'confidence' => 'MEDIUM']),
        ];
        $adapter = $this->configurationAdapter();
        $findings = $adapter->normalize(new BoundedResult(ExecutionOutcome::Completed, 1, json_encode($scanned + self::report($results), JSON_THROW_ON_ERROR), ''));

        $this->assertCount(2, $findings);
        $this->assertSame([
            'category' => 'configuration', 'confidence' => 'high', 'cve' => null, 'cvss_tenths' => null, 'cvss_vector' => null, 'cwe' => 'CWE-78',
            'line' => 12, 'occurrence' => '12:9-12:40', 'provider' => 'semgrep-config', 'provider_sha256' => str_repeat('a', 64),
            'provider_version' => '1.188.0', 'rule' => 'kcode.config.github-actions.untrusted-context-in-run', 'schema_version' => '1.0', 'severity' => 'high',
            'subject' => '.github/workflows/ci.yml', 'subject_kind' => 'source',
        ], SecurityFindingRecord::fields($findings[0]));
        $this->assertSame(['docker/php.ini', 'low', 'CWE-209', 'configuration'], [SecurityFindingRecord::fields($findings[1])['subject'], SecurityFindingRecord::fields($findings[1])['severity'], SecurityFindingRecord::fields($findings[1])['cwe'], SecurityFindingRecord::fields($findings[1])['category']]);
        $this->assertSame([], $adapter->normalize(new BoundedResult(ExecutionOutcome::Completed, 0, json_encode($scanned + self::report([]), JSON_THROW_ON_ERROR), '')));
    }

    /** @param array<string, mixed> $report */
    #[Group('fail-closed')]
    #[Test]
    #[DataProvider('inadmissibleConfigurationResults')]
    public function rejectsAConfigurationResultItCannotTrust(array $report, int $exitCode, string $message): void
    {
        try {
            $this->configurationAdapter()->normalize(new BoundedResult(ExecutionOutcome::Completed, $exitCode, json_encode($report, JSON_THROW_ON_ERROR), ''));
            $this->fail('An inadmissible result was admitted.');
        } catch (InvalidArgumentException $exception) {
            $this->assertSame($message, $exception->getMessage());
        }
    }

    /** @return iterable<string, array{array<string, mixed>, int, string}> */
    public static function inadmissibleConfigurationResults(): iterable
    {
        $scanned = ['paths' => ['scanned' => ['.github/workflows/ci.yml', 'Dockerfile', 'composer.json', 'docker/php.ini']]];
        $match = self::match('kcode.config.dockerfile.last-user-is-root', 'Dockerfile', 4, 'MEDIUM', []);
        $partial = 'Semgrep report is partial, failed or from another version.';
        $incomplete = 'Semgrep did not scan every file in scope, or its exit status contradicts its report.';

        yield 'workflow that is not valid YAML' => [['errors' => [['code' => 3, 'level' => 'warn', 'type' => 'Other syntax error', 'message' => 'error-canary', 'path' => '.github/workflows/ci.yml']]] + $scanned + self::report([]), 0, $partial];
        yield 'Dockerfile parsed in part, next to a finding' => [['errors' => [['code' => 3, 'level' => 'warn', 'type' => ['PartialParsing', []], 'message' => 'error-canary', 'path' => 'Dockerfile']]] + $scanned + self::report([$match]), 1, $partial];
        yield 'configuration file no rule read' => [['paths' => ['scanned' => ['.github/workflows/ci.yml', 'composer.json', 'docker/php.ini']]] + self::report([]), 0, $incomplete];
        yield 'only the source files scanned' => [self::report([]), 0, $incomplete];
        yield 'finding in a file outside the scope' => [$scanned + self::report([['path' => 'vendor/acme/Dockerfile'] + $match]), 1, 'Unsupported Semgrep finding.'];
    }

    /** @param array<mixed>|null $metadata */
    #[Test]
    #[DataProvider('classifications')]
    public function mapsSeverityConfidenceAndWeakness(mixed $severity, ?array $metadata, string $expectedSeverity, string $expectedConfidence, ?string $expectedWeakness): void
    {
        $match = self::match('kcode.php.rule', 'src/Page.php', 1, $severity, $metadata);
        $record = SecurityFindingRecord::fields($this->adapter()->normalize(new BoundedResult(ExecutionOutcome::Completed, 1, json_encode(self::report([$match]), JSON_THROW_ON_ERROR), ''))[0]);

        $this->assertSame([$expectedSeverity, $expectedConfidence, $expectedWeakness], [$record['severity'], $record['confidence'], $record['cwe']]);
    }

    /** @return iterable<string, array{mixed, array<mixed>|null, string, string, ?string}> */
    public static function classifications(): iterable
    {
        yield 'critical' => ['CRITICAL', ['confidence' => 'HIGH', 'cwe' => 'CWE-78'], 'critical', 'high', 'CWE-78'];
        yield 'legacy error level' => ['ERROR', [], 'high', 'unknown', null];
        yield 'legacy warning level' => ['WARNING', null, 'medium', 'unknown', null];
        yield 'low' => ['LOW', ['confidence' => 'LOW'], 'low', 'low', null];
        yield 'info' => ['INFO', ['confidence' => 'medium'], 'info', 'unknown', null];
        yield 'severity not graded' => ['EXPERIMENT', ['cwe' => 'see CWE-79'], 'unknown', 'unknown', null];
        yield 'severity missing' => [null, ['cwe' => [], 'confidence' => 3], 'unknown', 'unknown', null];
        yield 'severity that is not text' => [3, ['confidence' => 'HIGH'], 'unknown', 'high', null];
        yield 'metadata that is a list' => ['HIGH', ['CWE-78', 'HIGH'], 'high', 'unknown', null];
        yield 'weakness with a zero number' => ['HIGH', ['cwe' => 'CWE-0: none'], 'high', 'unknown', null];
        yield 'weakness followed by text' => ['HIGH', ['cwe' => 'CWE-611'], 'high', 'unknown', 'CWE-611'];
        yield 'weakness list that does not start with text' => ['HIGH', ['cwe' => [611]], 'high', 'unknown', null];
    }

    /** @param array<string, mixed>|list<mixed>|string $report */
    #[Group('fail-closed')]
    #[Test]
    #[DataProvider('inadmissibleResults')]
    public function rejectsAResultItCannotTrust(ExecutionOutcome $outcome, ?int $exitCode, array|string $report, string $stderr, string $message, string $class = SemgrepInvalidReportException::class): void
    {
        try {
            $this->adapter()->normalize(new BoundedResult($outcome, $exitCode, \is_string($report) ? $report : json_encode($report, JSON_THROW_ON_ERROR), $stderr));
            $this->fail('An inadmissible result was admitted.');
        } catch (InvalidArgumentException|JsonException $exception) {
            $this->assertSame([$class, $message], [$exception::class, $exception->getMessage()]);
        }
    }

    /** @return iterable<string, array{0: ExecutionOutcome, 1: ?int, 2: array<string, mixed>|list<mixed>|string, 3: string, 4: string, 5?: string}> */
    public static function inadmissibleResults(): iterable
    {
        $match = self::match('kcode.php.eval-of-dynamic-code', 'src/Page.php', 5, 'HIGH', []);
        $found = self::report([$match]);
        $lineZero = ['start' => ['line' => 0, 'col' => 1]] + $match;
        $refused = 'Semgrep did not produce an admissible result.';
        $partial = 'Semgrep report is partial, failed or from another version.';
        $scannedPath = 'Invalid Semgrep scanned path.';
        $incomplete = 'Semgrep did not scan every file in scope, or its exit status contradicts its report.';
        $unsupported = 'Unsupported Semgrep finding.';
        $location = 'Invalid Semgrep finding location.';

        yield 'timeout' => [ExecutionOutcome::Timeout, null, '', '', $refused, SemgrepIncompleteScanException::class];
        yield 'completed without an exit status' => [ExecutionOutcome::Completed, null, self::report([]), '', $refused, SemgrepIncompleteScanException::class];
        yield 'fatal error' => [ExecutionOutcome::Completed, 2, self::report([]), '', $refused, SemgrepIncompleteScanException::class];
        yield 'missing configuration' => [ExecutionOutcome::Completed, 7, self::report([]), '', $refused, SemgrepIncompleteScanException::class];
        yield 'diagnostic on the error stream' => [ExecutionOutcome::Completed, 0, self::report([]), 'stderr-canary', $refused, SemgrepIncompleteScanException::class];
        yield 'diagnostic next to a report cut short' => [ExecutionOutcome::Completed, 1, '{"version":"1.188.0","results":[', " warning\n", $refused, SemgrepIncompleteScanException::class];
        yield 'findings with a success status' => [ExecutionOutcome::Completed, 0, $found, '', $incomplete];
        yield 'no finding with the finding status' => [ExecutionOutcome::Completed, 1, self::report([]), '', $incomplete];
        yield 'report cut short' => [ExecutionOutcome::Completed, 1, '{"version":"1.188.0","results":[', '', 'Syntax error', JsonException::class];
        yield 'report nested too deep' => [ExecutionOutcome::Completed, 0, str_repeat('[', 65) . str_repeat(']', 65), '', 'Maximum stack depth exceeded', JsonException::class];
        yield 'report is a list' => [ExecutionOutcome::Completed, 0, [], '', $partial];
        yield 'another version' => [ExecutionOutcome::Completed, 0, ['version' => '1.187.0'] + self::report([]), '', $partial];
        yield 'version missing' => [ExecutionOutcome::Completed, 0, array_diff_key(self::report([]), ['version' => true]), '', $partial];
        yield 'syntax error in a target' => [ExecutionOutcome::Completed, 0, ['errors' => [['code' => 3, 'level' => 'warn', 'type' => 'Syntax error', 'message' => 'error-canary']]] + self::report([]), '', $partial];
        yield 'errors missing' => [ExecutionOutcome::Completed, 0, array_diff_key(self::report([]), ['errors' => true]), '', $partial];
        yield 'errors given as a map' => [ExecutionOutcome::Completed, 0, ['errors' => ['first' => 'error-canary']] + self::report([]), '', $partial];
        yield 'skipped rule' => [ExecutionOutcome::Completed, 0, ['skipped_rules' => [['rule_id' => 'kcode.php.rule']]] + self::report([]), '', $partial];
        yield 'skipped rules given as text' => [ExecutionOutcome::Completed, 0, ['skipped_rules' => 'none'] + self::report([]), '', $partial];
        yield 'skipped rules given as null' => [ExecutionOutcome::Completed, 0, ['skipped_rules' => null] + self::report([]), '', $partial];
        yield 'results missing' => [ExecutionOutcome::Completed, 0, array_diff_key(self::report([]), ['results' => true]), '', $partial];
        yield 'results is a map' => [ExecutionOutcome::Completed, 1, ['results' => ['first' => $match]] + self::report([]), '', $partial];
        yield 'results given as text' => [ExecutionOutcome::Completed, 1, ['results' => 'none'] + self::report([]), '', $partial];
        yield 'scanned paths missing' => [ExecutionOutcome::Completed, 0, array_diff_key(self::report([]), ['paths' => true]), '', $partial];
        yield 'paths given as a list' => [ExecutionOutcome::Completed, 0, ['paths' => ['src/Http/Client.php', 'src/Page.php']] + self::report([]), '', $partial];
        yield 'paths without the scanned ones' => [ExecutionOutcome::Completed, 0, ['paths' => ['skipped' => []]] + self::report([]), '', $partial];
        yield 'scanned paths given as text' => [ExecutionOutcome::Completed, 0, ['paths' => ['scanned' => 'src/Page.php']] + self::report([]), '', $partial];
        yield 'scanned paths is not a list of names' => [ExecutionOutcome::Completed, 0, ['paths' => ['scanned' => [['src/Page.php']]]] + self::report([]), '', $scannedPath];
        yield 'scanned path that is not a name, from another version' => [ExecutionOutcome::Completed, 0, ['version' => '1.187.0', 'paths' => ['scanned' => [7]]] + self::report([]), '', $partial];
        yield 'scanned path that is not a name, next to findings with a success status' => [ExecutionOutcome::Completed, 0, ['paths' => ['scanned' => ['src/Http/Client.php', 'src/Page.php', 7]]] + $found, '', $scannedPath];
        yield 'source file not scanned' => [ExecutionOutcome::Completed, 0, ['paths' => ['scanned' => ['src/Page.php']]] + self::report([]), '', $incomplete];
        yield 'no file scanned' => [ExecutionOutcome::Completed, 0, ['paths' => ['scanned' => []]] + self::report([]), '', $incomplete];
        yield 'finding that is not an object, with a success status' => [ExecutionOutcome::Completed, 0, self::report(['kcode.php.rule']), '', $incomplete];
        yield 'finding is not an object' => [ExecutionOutcome::Completed, 1, self::report(['kcode.php.rule']), '', $unsupported];
        yield 'finding outside the scope' => [ExecutionOutcome::Completed, 1, self::report([['path' => 'vendor/a.php'] + $match]), '', $unsupported];
        yield 'finding without a rule' => [ExecutionOutcome::Completed, 1, self::report([array_diff_key($match, ['check_id' => true])]), '', $unsupported];
        yield 'finding with an unsupported rule name' => [ExecutionOutcome::Completed, 1, self::report([['check_id' => 'rule with spaces'] + $match]), '', 'Invalid finding identity.', InvalidSecurityFindingException::class];
        yield 'finding without a path' => [ExecutionOutcome::Completed, 1, self::report([array_diff_key($match, ['path' => true])]), '', $unsupported];
        yield 'finding whose path is a list' => [ExecutionOutcome::Completed, 1, self::report([['path' => ['src/Page.php']] + $match]), '', $unsupported];
        yield 'finding without a start' => [ExecutionOutcome::Completed, 1, self::report([array_diff_key($match, ['start' => true])]), '', $unsupported];
        yield 'finding whose end is a number' => [ExecutionOutcome::Completed, 1, self::report([['end' => 40] + $match]), '', $unsupported];
        yield 'finding without details' => [ExecutionOutcome::Completed, 1, self::report([array_diff_key($match, ['extra' => true])]), '', $unsupported];
        yield 'finding whose details are a list' => [ExecutionOutcome::Completed, 1, self::report([['extra' => ['HIGH']] + $match]), '', $unsupported];
        yield 'finding at line zero' => [ExecutionOutcome::Completed, 1, self::report([$lineZero]), '', $location];
        yield 'finding without an end column' => [ExecutionOutcome::Completed, 1, self::report([['end' => ['line' => 5]] + $match]), '', $location];
        yield 'finding with a column given as text' => [ExecutionOutcome::Completed, 1, self::report([['start' => ['line' => 5, 'col' => '9']] + $match]), '', $location];
        yield 'finding outside the scope at line zero' => [ExecutionOutcome::Completed, 1, self::report([['path' => 'vendor/a.php'] + $lineZero]), '', $unsupported];
        yield 'finding without details at line zero' => [ExecutionOutcome::Completed, 1, self::report([array_diff_key($lineZero, ['extra' => true])]), '', $unsupported];
        yield 'finding at line zero with an unsupported rule name' => [ExecutionOutcome::Completed, 1, self::report([['check_id' => 'rule with spaces'] + $lineZero]), '', $location];
        yield 'finding at line zero before one outside the scope' => [ExecutionOutcome::Completed, 1, self::report([$lineZero, ['path' => 'vendor/a.php'] + $match]), '', $location];
        yield 'finding outside the scope before one at line zero' => [ExecutionOutcome::Completed, 1, self::report([['path' => 'vendor/a.php'] + $match, $lineZero]), '', $unsupported];
    }

    #[Test]
    public function openGrepIsExplicitlySelectedAndPinned(): void
    {
        $adapter = $this->openGrep();
        $this->assertSame('opengrep', $adapter->id());
        $this->assertSame([
            'scan', '--json', '--quiet', '--error', '--no-rewrite-rule-ids',
            '--disable-nosem', '--no-git-ignore', '--max-target-bytes=0',
            '--config=' . $this->workspace . '/semgrep-php.yaml', 'src/Http/Client.php', 'src/Page.php',
        ], $adapter->arguments());
        $this->assertFileEquals(SemgrepAdapter::RULES, $this->workspace . '/semgrep-php.yaml');
        $this->assertFalse(RuleEngine::OpenGrep->supports('2.2.1'));
        $this->assertFalse(RuleEngine::OpenGrep->supports('1.188.0'));
        $this->expectException(SemgrepUnsupportedVersionException::class);
        new SemgrepAdapter('2.2.1', Sha256::from(str_repeat('a', 64)), new SourceScope($this->root, ['src']), $this->workspace, RuleEngine::OpenGrep);
    }

    #[Test]
    public function openGrepKeepsSuppressedFindingsEvenWhenItExitsZero(): void
    {
        $match = self::match('kcode.php.eval-of-dynamic-code', 'src/Page.php', 5, 'HIGH', ['confidence' => 'HIGH']);
        $match['extra']['is_ignored'] = true;
        $report = ['version' => '2.2.0'] + self::report([$match]);
        $findings = $this->openGrep()->normalize(new BoundedResult(ExecutionOutcome::Completed, 0, json_encode($report, JSON_THROW_ON_ERROR), ''));
        $this->assertCount(1, $findings);
        $this->assertSame('opengrep', SecurityFindingRecord::fields($findings[0])['provider']);
        $this->assertSame('high', SecurityFindingRecord::fields($findings[0])['severity']);
        $match['extra']['is_ignored'] = false;
        $findings = $this->openGrep()->normalize(new BoundedResult(ExecutionOutcome::Completed, 1, json_encode(['version' => '2.2.0'] + self::report([$match]), JSON_THROW_ON_ERROR), ''));
        $this->assertCount(1, $findings);
        $this->assertSame([], $this->openGrep()->normalize(new BoundedResult(ExecutionOutcome::Completed, 0, json_encode(['version' => '2.2.0'] + self::report([]), JSON_THROW_ON_ERROR), '')));
    }

    /** @param array<string, mixed> $changes */
    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('invalidOpenGrepReports')]
    public function rejectsIncompleteOpenGrepReports(array $changes, int $exit): void
    {
        $report = $changes + ['version' => '2.2.0'] + self::report([]);
        $this->expectException(SemgrepInvalidReportException::class);
        $this->openGrep()->normalize(new BoundedResult(ExecutionOutcome::Completed, $exit, json_encode($report, JSON_THROW_ON_ERROR), ''));
    }

    /** @return iterable<string, array{array<string, mixed>, int}> */
    public static function invalidOpenGrepReports(): iterable
    {
        $match = self::match('kcode.php.eval-of-dynamic-code', 'src/Page.php', 5, 'HIGH', ['confidence' => 'HIGH']);
        yield 'missing ignored indicator' => [['results' => [$match]], 1];
        $match['extra']['is_ignored'] = 'false';
        yield 'invalid ignored indicator' => [['results' => [$match]], 1];
        $match['extra']['is_ignored'] = false;
        yield 'zero exit hides unignored finding' => [['results' => [$match]], 0];
        $match['extra']['is_ignored'] = true;
        yield 'one exit with only ignored finding' => [['results' => [$match]], 1];
        yield 'missing file' => [['paths' => ['scanned' => ['src/Page.php']]], 0];
        yield 'extra file' => [['paths' => ['scanned' => ['src/Page.php', 'src/Http/Client.php', 'other.php']]], 0];
        yield 'duplicate file' => [['paths' => ['scanned' => ['src/Page.php', 'src/Http/Client.php', 'src/Page.php']]], 0];
        yield 'reported parser error' => [['errors' => [['type' => 'Partial parsing']]], 0];
        yield 'skipped rule' => [['skipped_rules' => [['rule_id' => 'rule']]], 0];
        yield 'wrong report version' => [['version' => '2.2.1'], 0];
    }

    private function openGrep(): SemgrepAdapter
    {
        return new SemgrepAdapter('2.2.0', Sha256::from(str_repeat('a', 64)), new SourceScope($this->root, ['src']), $this->workspace, RuleEngine::OpenGrep);
    }

    private function adapter(): SemgrepAdapter
    {
        return new SemgrepAdapter('1.188.0', Sha256::from(str_repeat('a', 64)), new SourceScope($this->root, ['src']), $this->workspace);
    }

    /** The project gains a workflow, a Dockerfile, a manifest and an ini file; the scope is listed when the adapter is made. */
    private function configurationAdapter(): SemgrepAdapter
    {
        foreach (['.github/workflows/ci.yml', 'Dockerfile', 'composer.json', 'docker/php.ini'] as $file) {
            if (! is_dir(\dirname($this->root . '/' . $file))) {
                mkdir(\dirname($this->root . '/' . $file), 0o700, true);
            }
            touch($this->root . '/' . $file);
        }

        return new SemgrepAdapter('1.188.0', Sha256::from(str_repeat('a', 64)), new ConfigurationScope($this->root), $this->workspace);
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
     * @param array<mixed>|null $metadata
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

    #[Test]
    public function usesTheOfficialFailureFamiliesAndFixedCodes(): void
    {
        foreach ([
            [SemgrepUnsupportedVersionException::class, Configuration::class, 9660],
            [SemgrepUnauditableScopeException::class, Configuration::class, 9661],
            [SemgrepIncompleteScanException::class, Runtime::class, 9662],
            [SemgrepInvalidReportException::class, Runtime::class, 9663],
        ] as [$class, $family, $code]) {
            $type = new \ReflectionClass($class);
            $this->assertTrue($type->isFinal());
            $this->assertTrue($type->getConstructor()?->isPrivate());
            $this->assertTrue($type->implementsInterface($family));
            $this->assertTrue($type->isSubclassOf(InvalidArgumentException::class));
            foreach ($type->getMethods(\ReflectionMethod::IS_STATIC) as $factory) {
                if ($factory->isPublic() && $factory->getDeclaringClass()->getName() === $class) {
                    $failure = $factory->invoke(null);
                    $this->assertInstanceOf($class, $failure);
                    $this->assertSame($code, $failure->getCode());
                }
            }
        }
    }
}
