<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Integration;

use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;

use KaririCode\Devkit\Command\AbstractSecurityScanCommand;
use KaririCode\Devkit\Command\AdmittedSourceScan;
use KaririCode\Devkit\Command\SecurityScanCommand;
use KaririCode\Devkit\Command\SupportedProvider;
use KaririCode\Devkit\Exception\InvalidSecurityPolicyException;
use KaririCode\Devkit\Security\EvidenceContext;
use KaririCode\Devkit\Security\RunId;
use KaririCode\Devkit\Security\ScannedSource;
use KaririCode\Devkit\Security\SecurityConfiguration;
use KaririCode\Devkit\Security\SecurityEvidence;
use KaririCode\Devkit\Security\SecurityPolicyReader;
use KaririCode\Devkit\Tests\Integration\Support\KcodeTestCase;
use KaririCode\Devkit\ValueObject\GitRevision;
use KaririCode\Devkit\ValueObject\Sha256;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

/**
 * CLI contract of `security:scan` with stand-in executables in place of the tools.
 * The real tools are exercised by tests/security-scan-real.php.
 */
#[CoversClass(AbstractSecurityScanCommand::class)]
#[CoversClass(SecurityScanCommand::class)]
#[CoversClass(AdmittedSourceScan::class)]
#[CoversClass(SupportedProvider::class)]
#[CoversClass(InvalidSecurityPolicyException::class)]
final class SecurityScanCommandTest extends KcodeTestCase
{
    private const array VERSIONS = [
        'composer-audit' => '2.8.12', 'composer-audit-toolchain' => '2.8.12', 'gitleaks' => '8.30.1', 'psalm-taint' => '6.21.4', 'semgrep' => '1.188.0',
    ];
    private const string REVISION = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
    private const string SOURCE = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';
    private const string NO_ADVISORY = '{"advisories":[],"abandoned":[]}';
    private const string ADVISORY = '{"advisories":{"erusev/parsedown":[{"advisoryId":"PKSA-x5pn-v2gj-rt1g","packageName":"erusev/parsedown","title":"title-canary","cve":"CVE-2019-10905","severity":"high"}]},"abandoned":[]}';
    private const string LEAK = '[{"RuleID":"github-pat","Description":"description-canary","StartLine":2,"EndLine":2,"StartColumn":14,"EndColumn":53,"Match":"REDACTED","Secret":"REDACTED","File":"config/app.env","SymlinkFile":"","Commit":"","Entropy":4.9,"Fingerprint":"config/app.env:github-pat:2"}]';

    /** Directory of the stand-in tools, their logs and the owner documents. */
    private string $directory;

    /** Temporary directory given to the command, so a workspace it leaves behind is seen. */
    private string $temporary;

    /** @var list<string>|null Required provider ids; every configured provider when null */
    private ?array $required = null;

    /** @var array<string, array<string, mixed>> Configuration fields that replace the defaults, by provider id */
    private array $entries = [];

    /** @var array<string, string> Version by configured provider id */
    private array $configured = self::VERSIONS;

    /** @var array<string, string>|null */
    private ?array $transport = null;

    protected function setUp(): void
    {
        if ('Linux' !== PHP_OS_FAMILY) {
            $this->markTestSkipped('The pinned provider path supports Linux only.');
        }
        parent::setUp();
        $this->directory = \dirname($this->projectRoot) . '/scan';
        $this->temporary = $this->directory . '/tmp';
        mkdir($this->temporary, 0o700, true);
        mkdir($this->directory . '/log', 0o700);
        mkdir($this->directory . '/out', 0o700);
        file_put_contents($this->directory . '/policy.json', $this->policy('high'));

        file_put_contents($this->projectRoot . '/src/Page.php', "<?php\n\ndeclare(strict_types=1);\n\necho 'page';\n");
        file_put_contents($this->projectRoot . '/composer.lock', '{"packages":[],"packages-dev":[]}');
        mkdir($this->projectRoot . '/vendor');
        file_put_contents($this->projectRoot . '/vendor/autoload.php', "<?php\n");
        mkdir($this->projectRoot . '/.kcode');
        file_put_contents($this->projectRoot . '/.kcode/composer.json', '{"name":"kariricode/devkit-tools"}');
        file_put_contents($this->projectRoot . '/.kcode/composer.lock', '{"packages":[],"packages-dev":[]}');

        $this->tool('composer-audit', self::NO_ADVISORY);
        $this->tool('composer-audit-toolchain', self::NO_ADVISORY);
        $this->tool('gitleaks', '[]');
        $this->tool('psalm-taint', '[]');
        $this->tool('semgrep', self::semgrep([]));
    }

    #[Test]
    public function printsItsUsageWithoutAProjectOrATool(): void
    {
        foreach (['--help', '-h'] as $flag) {
            $result = $this->kcode(['security:scan', $flag], \dirname($this->projectRoot));

            $this->assertSame(0, $result['exitCode']);
            $this->assertStringContainsString('Usage: kcode [--no-docker] security:scan --config=<file>', $result['stdout']);
            $this->assertStringContainsString('Exit codes: 0 every required provider completed and no finding blocks;', $result['stdout']);
            $this->assertStringContainsString('semgrep-config (composer.json, GitHub Actions workflows, Dockerfiles', $result['stdout']);
            $this->assertSame('', $result['stderr']);
        }
        $this->assertSame([], $this->started());
    }

    #[Test]
    public function keepsTheEarlierSecurityCommandsNextToTheNewOne(): void
    {
        $listing = (string) preg_replace('/\x1b\[[0-9;]*m/', '', $this->kcode(['--help'])['stdout']);

        foreach (['security', 'security:sca', 'security:scan', 'secret:scan', 'sbom'] as $command) {
            $this->assertMatchesRegularExpression(\sprintf('/^  %s +[A-Z]/m', preg_quote($command, '/')), $listing);
        }
    }

    #[Test]
    public function passesWhenEveryProviderCompletesWithoutAFinding(): void
    {
        $json = $this->directory . '/out/evidence.json';
        $sarif = $this->directory . '/out/scan.sarif';
        file_put_contents($json, 'a report of an earlier run');
        $result = $this->scan(['json' => $json, 'sarif' => $sarif]);

        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertSame('', $result['stderr']);
        $this->assertStringStartsWith('Security scan of revision ' . self::REVISION . " (clean)\n", $result['stdout']);
        foreach (self::VERSIONS as $id => $version) {
            $this->assertMatchesRegularExpression(\sprintf('/^  %s +%s +complete +0 +0$/m', preg_quote($id, '/'), preg_quote($version, '/')), $result['stdout']);
        }
        $this->assertStringContainsString("\nResult: passed. Every required provider completed and no finding blocks.\n", $result['stdout']);
        $this->assertStringNotContainsString('Notes:', $result['stdout']);
        $this->assertSame(['composer-audit', 'composer-audit-toolchain', 'gitleaks', 'psalm-taint', 'semgrep'], $this->started());

        $bytes = (string) file_get_contents($json);
        $this->assertStringEndsWith('Evidence SHA-256: ' . hash('sha256', $bytes) . "\n", $result['stdout']);
        $evidence = $this->decode($bytes);
        $this->assertSame(['passed' => true, 'reasons' => []], $evidence['decision']);
        $this->assertSame(array_keys(self::VERSIONS), array_column($evidence['reports'], 'provider'));
        $this->assertSame(['complete'], array_values(array_unique(array_column($evidence['reports'], 'status'))));
        $this->assertSame([self::REVISION, self::SOURCE, false], [$evidence['context']['revision'], $evidence['context']['source_sha256'], $evidence['context']['dirty']]);
        // The file holds the canonical bytes, so the owner can verify it with the documents the run was given.
        $this->assertTrue(SecurityEvidence::verify(
            $bytes,
            Sha256::of($bytes),
            new EvidenceContext(
                SecurityConfiguration::fromJson((string) file_get_contents($this->directory . '/config.json')),
                SecurityPolicyReader::read(['schema_version' => '1.0', 'minimum_blocking_severity' => 'high']),
                new ScannedSource(GitRevision::from(self::REVISION), Sha256::from(self::SOURCE), false),
                RunId::tryFrom($evidence['context']['run_id']) ?? $this->fail('The evidence names no run.'),
            ),
        )->passed);

        $document = $this->decode((string) file_get_contents($sarif));
        $this->assertSame('2.1.0', $document['version']);
        $this->assertSame(array_keys(self::VERSIONS), array_map(static fn(array $run): string => $run['tool']['driver']['name'], $document['runs']));
        foreach ($document['runs'] as $run) {
            $this->assertSame([[], true, hash('sha256', $bytes)], [$run['results'], $run['invocations'][0]['executionSuccessful'], $run['properties']['evidenceSha256']]);
        }
        $this->assertSame(['evidence.json', 'scan.sarif'], $this->entries($this->directory . '/out'));
    }

    #[Test]
    public function recordsUncommittedChangesInTheSummaryAndTheEvidence(): void
    {
        $json = $this->directory . '/out/evidence.json';
        $result = $this->scan(['state' => 'dirty', 'json' => $json, 'revision' => str_repeat('c', 64)]);

        $this->assertSame(0, $result['exitCode']);
        $this->assertStringStartsWith('Security scan of revision ' . str_repeat('c', 64) . " (with uncommitted changes)\n", $result['stdout']);
        $this->assertTrue($this->decode((string) file_get_contents($json))['context']['dirty']);
    }

    #[Test]
    public function givesEveryToolAnExplicitEnvironmentAndRemovesItsWorkspace(): void
    {
        $result = $this->scan([], ['KCODE_TEST_CANARY' => 'inherited-canary', 'COMPOSER_AUTH' => 'inherited-canary']);

        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $workspaces = [];
        foreach (array_keys(self::VERSIONS) as $id) {
            $this->assertSame(1, preg_match('~\A(/[^|:]+/kcode-scan-[0-9a-f]{16})/bin:/usr/bin:/bin\|(.*)\n\z~', $this->logged($id, 'environment'), $match), $id);
            $workspaces[] = $match[1];
            $this->assertSame(\sprintf('%1$s/home|%1$s/composer|1.0.0|unset|%2$s', $match[1], $this->projectRoot), $match[2], $id);
            $this->assertSame("ready\n", $this->logged($id, 'workspace'), $id);
        }
        $this->assertSame([$this->temporary . '/' . basename($workspaces[0])], array_values(array_unique($workspaces)));
        $this->assertSame([], $this->entries($this->temporary));
    }

    #[Test]
    public function ownerTransportIsScopedToTheTwoComposerProviders(): void
    {
        $endpoint = 'https://proxy.example.invalid:443';
        $this->transport = ['mode' => 'proxy', 'endpoint' => $endpoint];
        $result = $this->scan([], [
            'http_proxy' => 'ambient-canary', 'https_proxy' => 'ambient-canary',
            'HTTPS_PROXY' => 'ambient-canary', 'NO_PROXY' => 'ambient-canary',
            'COMPOSER_AUTH' => 'ambient-canary', 'CURL_CA_BUNDLE' => 'ambient-canary',
        ]);
        self::assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        foreach (array_keys(self::VERSIONS) as $id) {
            $expected = str_starts_with($id, 'composer-audit') ? "$endpoint|$endpoint" : 'unset|unset';
            self::assertSame($expected . "|unset|unset|unset|unset\n", $this->logged($id, 'transport'));
        }
        $this->transport = ['mode' => 'direct'];
        $direct = $this->scan([], ['http_proxy' => 'ambient-canary', 'https_proxy' => 'ambient-canary']);
        self::assertSame(0, $direct['exitCode']);
        foreach (array_keys(self::VERSIONS) as $id) {
            self::assertSame("unset|unset|unset|unset|unset|unset\n", $this->logged($id, 'transport'));
        }
    }

    #[Group('fail-closed')]
    #[Test]
    public function governedManifestRefusalDoesNotChangeLegacyAuditCoverage(): void
    {
        file_put_contents($this->projectRoot . '/composer.json', '{"config":{"secure-http":false}}');
        $this->tool('composer-audit', self::ADVISORY, 1);
        $json = $this->directory . '/out/evidence.json';

        $legacy = $this->scan(['json' => $json]);
        self::assertSame(1, $legacy['exitCode'], $legacy['stdout'] . $legacy['stderr']);
        $legacyReports = array_column($this->decode((string) file_get_contents($json))['reports'], null, 'provider');
        self::assertSame('complete', $legacyReports['composer-audit']['status']);
        self::assertNotEmpty($legacyReports['composer-audit']['findings']);

        $this->transport = ['mode' => 'direct'];
        $governed = $this->scan(['json' => $json]);
        self::assertSame(2, $governed['exitCode'], $governed['stdout'] . $governed['stderr']);
        $reports = array_column($this->decode((string) file_get_contents($json))['reports'], null, 'provider');
        self::assertSame('error', $reports['composer-audit']['status']);
        self::assertSame([], $reports['composer-audit']['findings']);
        self::assertSame('complete', $reports['composer-audit-toolchain']['status']);
        self::assertStringContainsString('The audited composer.json overrides secure transport or certificate authority settings.', $governed['stdout']);
    }

    #[Group('fail-closed')]
    #[Test]
    public function transportFailureDoesNotReuseEarlierSuccessfulEvidence(): void
    {
        $this->transport = ['mode' => 'proxy', 'endpoint' => 'https://proxy.example.invalid:443'];
        $json = $this->directory . '/out/evidence.json';
        $clean = $this->scan(['json' => $json]);
        self::assertSame(0, $clean['exitCode']);
        $first = (string) file_get_contents($json);
        $this->tool('composer-audit', '', 100, 'transport-canary');
        $failed = $this->scan(['json' => $json]);
        $second = (string) file_get_contents($json);
        self::assertSame(2, $failed['exitCode']);
        self::assertNotSame($first, $second);
        $decision = $this->decode($second)['decision'];
        self::assertFalse($decision['passed']);
        self::assertContains('incomplete:composer-audit:error', $decision['reasons']);
        self::assertStringNotContainsString('transport-canary', $failed['stdout'] . $failed['stderr'] . $second);
        self::assertStringNotContainsString('proxy.example.invalid', $failed['stdout'] . $failed['stderr'] . $second);
    }

    #[Test]
    public function startsEveryToolWithTheArgumentsOfItsAdapter(): void
    {
        $this->scan();

        $this->assertSame("audit\n--locked\n--format=json\n--abandoned=fail\n--no-plugins\n--no-scripts\n--no-interaction\n--no-ansi\n", $this->logged('composer-audit', 'arguments'));
        $this->assertStringEndsWith("--no-ansi\n--working-dir=.kcode\n", $this->logged('composer-audit-toolchain', 'arguments'));
        $this->assertMatchesRegularExpression('~\Adir\n.*--redact=100\n.*--ignore-gitleaks-allow\n--config=/[^\n]+/kcode-scan-[0-9a-f]{16}/gitleaks\.toml\n\.\n\z~s', $this->logged('gitleaks', 'arguments'));
        $this->assertMatchesRegularExpression('~\A--taint-analysis\n--config=/[^\n]+/kcode-scan-[0-9a-f]{16}/psalm-taint\.xml\n--output-format=json\n--no-progress\n--no-cache\n\z~', $this->logged('psalm-taint', 'arguments'));
        $this->assertMatchesRegularExpression('~\Ascan\n--json\n.*--disable-nosem\n.*--config=/[^\n]+/kcode-scan-[0-9a-f]{16}/semgrep-php\.yaml\nsrc/Page\.php\n\z~s', $this->logged('semgrep', 'arguments'));
    }

    #[Test]
    public function failsWhenFindingsBlockAndExportsNormalizedFieldsOnly(): void
    {
        $this->tool('composer-audit', self::ADVISORY, 1);
        $this->tool('gitleaks', self::LEAK, 3, "9:40AM WRN leaks found: 1\n");
        $this->tool('psalm-taint', $this->issue($this->projectRoot), 2);
        $this->tool('semgrep', self::semgrep([$this->match('HIGH')]), 1);
        $json = $this->directory . '/out/evidence.json';
        $sarif = $this->directory . '/out/scan.sarif';
        $result = $this->scan(['json' => $json, 'sarif' => $sarif]);

        $this->assertSame(1, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertSame('', $result['stderr']);
        $this->assertStringContainsString(<<<'TEXT'
            Findings: 4, of which 4 block
              BLOCK  composer-audit: PKSA-x5pn-v2gj-rt1g in package erusev/parsedown (severity high, CVE-2019-10905)
              BLOCK  gitleaks: github-pat in config/app.env:2 (severity unknown)
              BLOCK  psalm-taint: TaintedHtml in src/Page.php:5 (severity unknown)
              BLOCK  semgrep: kcode.php.eval-of-dynamic-code in src/Page.php:5 (severity high, CWE-95)

            Result: failed. 4 finding(s) block.
            TEXT, $result['stdout']);
        $evidence = $this->decode((string) file_get_contents($json));
        $this->assertFalse($evidence['decision']['passed']);
        $this->assertCount(4, $evidence['decision']['reasons']);
        $this->assertSame([1, 0, 1, 1, 1], array_map(static fn(array $report): int => \count($report['findings']), $evidence['reports']));
        $document = $this->decode((string) file_get_contents($sarif));
        $this->assertSame([1, 0, 1, 1, 1], array_map(static fn(array $run): int => \count($run['results']), $document['runs']));
        $this->assertSame('composer.lock', $document['runs'][0]['results'][0]['locations'][0]['physicalLocation']['artifactLocation']['uri']);
        $this->assertSame(['uri' => 'src/Page.php', 'uriBaseId' => '%SRCROOT%'], $document['runs'][4]['results'][0]['locations'][0]['physicalLocation']['artifactLocation']);

        $exported = $result['stdout'] . file_get_contents($json) . file_get_contents($sarif);
        $this->assertStringNotContainsString('canary', $exported);
        $this->assertStringNotContainsString('REDACTED', $exported);
    }

    #[Test]
    #[DataProvider('thresholds')]
    public function appliesThePolicyThreshold(string $threshold, string $severity, int $expected, string $line): void
    {
        file_put_contents($this->directory . '/policy.json', $this->policy($threshold));
        $this->tool('semgrep', self::semgrep([$this->match($severity)]), 1);
        $result = $this->scan();

        $this->assertSame($expected, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertStringContainsString(\sprintf('Policy: a finding of severity %s or higher blocks;', $threshold), $result['stdout']);
        $this->assertStringContainsString($line, $result['stdout']);
    }

    /** @return iterable<string, array{string, string, int, string}> */
    public static function thresholds(): iterable
    {
        yield 'high finding under a critical threshold' => ['critical', 'HIGH', 0, "  allow  semgrep: kcode.php.eval-of-dynamic-code in src/Page.php:5 (severity high, CWE-95)\n\nResult: passed."];
        yield 'medium finding under a high threshold' => ['high', 'MEDIUM', 0, 'Findings: 1, of which 0 block'];
        yield 'medium finding under a medium threshold' => ['medium', 'MEDIUM', 1, 'Result: failed. 1 finding(s) block.'];
        yield 'info finding under an info threshold' => ['info', 'INFO', 1, '  BLOCK  semgrep: kcode.php.eval-of-dynamic-code in src/Page.php:5 (severity info, CWE-95)'];
        yield 'ungraded finding under a critical threshold' => ['critical', 'EXPERIMENT', 1, '  BLOCK  semgrep: kcode.php.eval-of-dynamic-code in src/Page.php:5 (severity unknown, CWE-95)'];
    }

    #[Test]
    #[DataProvider('failingTools')]
    public function reportsAToolFailureAsIncompleteWithoutItsOutput(string $id, string $stdout, int $exitCode, string $stderr): void
    {
        $this->tool($id, $stdout, $exitCode, $stderr);
        $json = $this->directory . '/out/evidence.json';
        $sarif = $this->directory . '/out/scan.sarif';
        $result = $this->scan(['json' => $json, 'sarif' => $sarif]);

        $this->assertSame(2, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertMatchesRegularExpression(\sprintf('/^  %s +[0-9.]+ +error +- +-$/m', preg_quote($id, '/')), $result['stdout']);
        $this->assertStringContainsString(\sprintf("Notes:\n  %s: the tool gave no admissible report: it failed, or its output was malformed, partial or over its limit.\n", $id), $result['stdout']);
        $this->assertStringContainsString("\nResult: incomplete. 1 required or selected control(s) did not complete; 0 finding(s) block.\n", $result['stdout']);
        $evidence = $this->decode((string) file_get_contents($json));
        $this->assertSame(['incomplete:' . $id . ':error'], $evidence['decision']['reasons']);
        $this->assertStringNotContainsString('canary', $result['stdout'] . $result['stderr'] . file_get_contents($json) . file_get_contents($sarif));
        $this->assertSame([], $this->entries($this->temporary));
    }

    /** @return iterable<string, array{string, string, int, string}> */
    public static function failingTools(): iterable
    {
        yield 'Composer without network' => ['composer-audit', '', 100, 'curl error 7 stderr-canary'];
        yield 'Composer report with a warning' => ['composer-audit-toolchain', self::NO_ADVISORY, 0, 'warning stderr-canary'];
        yield 'Gitleaks failure' => ['gitleaks', '', 1, '9:40AM FTL stderr-canary'];
        yield 'Gitleaks scan that skipped a file' => ['gitleaks', '[]', 0, "9:40AM WRN skipping file: permission denied path=stderr-canary\n"];
        yield 'Gitleaks report that is not redacted' => ['gitleaks', str_replace('"Secret":"REDACTED"', '"Secret":"secret-canary"', self::LEAK), 3, "9:40AM WRN leaks found: 1\n"];
        yield 'Psalm that could not analyse' => ['psalm-taint', 'Could not resolve config stdout-canary', 1, ''];
        yield 'Psalm report with a diagnostic' => ['psalm-taint', '[]', 0, 'Warning: stderr-canary'];
        yield 'Semgrep fatal error' => ['semgrep', '{"errors":[{"message":"error-canary"}]}', 2, ''];
        yield 'Semgrep report cut short' => ['semgrep', '{"version":"1.188.0","results":[{"extra":{"lines":"lines-canary"', 1, ''];
        yield 'Semgrep report of another release' => ['semgrep', str_replace('1.188.0', '1.187.0', self::semgrep([])), 0, ''];
        yield 'Semgrep scan that skipped a source file' => ['semgrep', str_replace('"src/Page.php"', '"src/Other.php"', self::semgrep([])), 0, ''];
        yield 'Semgrep scan with a target it could not parse' => ['semgrep', str_replace('"errors":[]', '"errors":[{"code":3,"message":"error-canary"}]', self::semgrep([])), 0, ''];
    }

    #[Test]
    public function reportsAToolOverItsLimitsAsIncomplete(): void
    {
        $this->tool('semgrep', self::semgrep([]), 0, '', 'exec sleep 5');
        $this->entries['semgrep'] = ['timeout_ms' => 300];
        $slow = $this->scan();
        $this->assertSame(2, $slow['exitCode'], $slow['stdout'] . $slow['stderr']);
        $this->assertMatchesRegularExpression('/^  semgrep +1\.188\.0 +timeout +- +-$/m', $slow['stdout']);
        $this->assertStringContainsString("  semgrep: the tool exceeded its configured time limit.\n", $slow['stdout']);

        $this->tool('semgrep', self::semgrep([]));
        $this->entries['semgrep'] = ['output_bytes' => 32];
        $verbose = $this->scan();
        $this->assertSame(2, $verbose['exitCode'], $verbose['stdout'] . $verbose['stderr']);
        $this->assertMatchesRegularExpression('/^  semgrep +1\.188\.0 +error +- +-$/m', $verbose['stdout']);
    }

    #[Test]
    public function reportsAnExecutableThatIsNotAdmittedAsIncomplete(): void
    {
        $this->entries['gitleaks'] = ['sha256' => str_repeat('0', 64)];
        $result = $this->scan();

        $this->assertSame(2, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertMatchesRegularExpression('/^  gitleaks +8\.30\.1 +unavailable +- +-$/m', $result['stdout']);
        $this->assertStringContainsString("  gitleaks: the executable was not admitted: it is missing, not a canonical protected path, or its SHA-256 differs from the configuration.\n", $result['stdout']);
        $this->assertNotContains('gitleaks', $this->started());

        unlink($this->directory . '/gitleaks');
        $this->entries = [];
        $missing = $this->scan();
        $this->assertSame(2, $missing['exitCode']);
        $this->assertMatchesRegularExpression('/^  gitleaks +8\.30\.1 +unavailable +- +-$/m', $missing['stdout']);
    }

    #[Test]
    public function keepsTheResultIncompleteWhenFindingsBlockNextToAFailure(): void
    {
        $this->tool('composer-audit', self::ADVISORY, 1);
        $this->tool('psalm-taint', '', 1, 'stderr-canary');
        $result = $this->scan();

        $this->assertSame(2, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertStringContainsString("Findings: 1, of which 1 block\n", $result['stdout']);
        $this->assertStringContainsString("\nResult: incomplete. 1 required or selected control(s) did not complete; 1 finding(s) block.\n", $result['stdout']);
    }

    /** @param array<string, string> $files Project files that make the provider refuse the scan */
    #[Test]
    #[DataProvider('refusals')]
    public function doesNotStartAToolOnAProjectItsProviderRefuses(string $id, array $files, ?string $removed, string $note): void
    {
        foreach ($files as $file => $content) {
            file_put_contents($this->projectRoot . '/' . $file, $content);
        }
        if (null !== $removed) {
            unlink($this->projectRoot . '/' . $removed);
        }
        $result = $this->scan();

        $this->assertSame(2, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertMatchesRegularExpression(\sprintf('/^  %s +[0-9.]+ +error +- +-$/m', preg_quote($id, '/')), $result['stdout']);
        $this->assertStringContainsString(\sprintf("  %s: %s\n", $id, $note), $result['stdout']);
        $this->assertNotContains($id, $this->started());
    }

    /** @return iterable<string, array{string, array<string, string>, ?string, string}> */
    public static function refusals(): iterable
    {
        yield 'Gitleaks ignore file' => ['gitleaks', ['.gitleaksignore' => "config/app.env:github-pat:2\n"], null, 'The project has a .gitleaksignore, which Gitleaks cannot be told to disregard; ignored findings cannot be reported.'];
        yield 'suppressed taint issue' => ['psalm-taint', ['src/Quiet.php' => "<?php\n/** @psalm-suppress TaintedHtml */\necho \$_GET['q'];\n"], null, 'The source suppresses Psalm taint issues with @psalm-suppress; suppressed findings cannot be reported.'];
        yield 'source file with a syntax error' => ['psalm-taint', ['src/Broken.php' => "<?php\nfunction {\n"], null, 'A PHP file in the source directories has a syntax error; Psalm would skip it without notice.'];
        yield 'dependencies not installed' => ['psalm-taint', [], 'vendor/autoload.php', 'Psalm needs the installed project dependencies: vendor/autoload.php is missing; run composer install first.'];
        yield 'toolchain not installed' => ['composer-audit-toolchain', [], '.kcode/composer.lock', 'The toolchain lock is missing: .kcode/composer.json and .kcode/composer.lock are required; run kcode init first.'];
        yield 'project without a lock' => ['composer-audit', [], 'composer.lock', 'A composer.json of at most 1 MiB and a composer.lock are required in the project root.'];
        yield 'audit policy in the manifest' => ['composer-audit-toolchain', ['.kcode/composer.json' => '{"config":{"audit":{"ignore":["PKSA-x5pn-v2gj-rt1g"]}}}'], null, 'The audited composer.json sets config.audit or config.policy; custom audit policies are not supported.'];
    }

    #[Test]
    public function refusesBothSourceScansWhenNoSourceFileIsFound(): void
    {
        unlink($this->projectRoot . '/src/Page.php');
        $result = $this->scan();

        $this->assertSame(2, $result['exitCode']);
        $this->assertStringContainsString("  psalm-taint: No PHP file was found in the declared source directories.\n", $result['stdout']);
        $this->assertStringContainsString("  semgrep: No PHP file was found in the declared source directories.\n", $result['stdout']);
        $this->assertSame(['composer-audit', 'composer-audit-toolchain', 'gitleaks'], $this->started());
    }

    #[Test]
    public function runsTheConfigurationScanOnTheConfigurationFilesOfTheProject(): void
    {
        $this->configurationScan(self::semgrep([], ['.github/workflows/ci.yml', 'Dockerfile', 'composer.json', 'docker/php/php.ini']), 0, [
            '.github/workflows/ci.yml' => "on: push\n", 'Dockerfile' => "FROM php:8.4-cli\n", 'docker/php/php.ini' => "display_errors = Off\n",
            // Outside the scope: dependencies, DevKit working files and files that are not configuration by name.
            'vendor/acme/tool/Dockerfile' => "FROM php\n", '.kcode/php.ini' => "display_errors = On\n", 'docs/pipeline.yml' => "on: push\n",
        ]);
        $json = $this->directory . '/out/evidence.json';
        $result = $this->scan(['json' => $json]);

        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertMatchesRegularExpression('/^  semgrep-config +1\.188\.0 +complete +0 +0$/m', $result['stdout']);
        $this->assertSame(['composer-audit', 'composer-audit-toolchain', 'gitleaks', 'psalm-taint', 'semgrep', 'semgrep-config'], $this->started());
        $this->assertMatchesRegularExpression(
            '~\Ascan\n--json\n.*--disable-nosem\n--no-git-ignore\n--max-target-bytes=0\n--scan-unknown-extensions\n--config=/[^\n]+/kcode-scan-[0-9a-f]{16}/semgrep-config\.yaml\n\.github/workflows/ci\.yml\nDockerfile\ncomposer\.json\ndocker/php/php\.ini\n\z~s',
            $this->logged('semgrep-config', 'arguments'),
        );
        $this->assertStringNotContainsString('--scan-unknown-extensions', $this->logged('semgrep', 'arguments'));
        $this->assertSame(['passed' => true, 'reasons' => []], $this->decode((string) file_get_contents($json))['decision']);
    }

    #[Test]
    public function runsTheConfigurationScanAsTheOnlyConfiguredProvider(): void
    {
        $this->configurationScan(self::semgrep([], ['composer.json']));
        $this->configured = ['semgrep-config' => '1.188.0'];
        $result = $this->scan();

        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertSame(['semgrep-config'], $this->started());
        $this->assertStringContainsString("\nResult: passed. Every required provider completed and no finding blocks.\n", $result['stdout']);
    }

    #[Test]
    public function reportsConfigurationFindingsUnderTheirOwnProvider(): void
    {
        $this->configurationScan(self::semgrep([
            $this->configurationMatch('kcode.config.dockerfile.remote-script-piped-to-interpreter', 'Dockerfile', 3, 'HIGH', 'CWE-494'),
            $this->configurationMatch('kcode.config.composer.all-plugins-allowed', 'composer.json', 1, 'MEDIUM', 'CWE-829'),
        ], ['Dockerfile', 'composer.json']), 1, ['Dockerfile' => "FROM php:8.4-cli\n\nRUN curl -fsSL https://example.test/install.sh | sh\n"]);
        $json = $this->directory . '/out/evidence.json';
        $sarif = $this->directory . '/out/scan.sarif';
        $result = $this->scan(['json' => $json, 'sarif' => $sarif]);

        $this->assertSame(1, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertSame('', $result['stderr']);
        $this->assertMatchesRegularExpression('/^  semgrep-config +1\.188\.0 +complete +2 +1$/m', $result['stdout']);
        $this->assertStringContainsString(<<<'TEXT'
            Findings: 2, of which 1 block
              BLOCK  semgrep-config: kcode.config.dockerfile.remote-script-piped-to-interpreter in Dockerfile:3 (severity high, CWE-494)
              allow  semgrep-config: kcode.config.composer.all-plugins-allowed in composer.json:1 (severity medium, CWE-829)

            Result: failed. 1 finding(s) block.
            TEXT, $result['stdout']);
        $reports = array_column($this->decode((string) file_get_contents($json))['reports'], null, 'provider');
        $this->assertSame([], $reports['semgrep']['findings']);
        $this->assertSame(
            [['configuration', 'source', 'Dockerfile', 3, 'semgrep-config'], ['configuration', 'source', 'composer.json', 1, 'semgrep-config']],
            array_map(static fn(array $finding): array => [$finding['category'], $finding['subject_kind'], $finding['subject'], $finding['line'], $finding['provider']], $reports['semgrep-config']['findings']),
        );
        $run = $this->decode((string) file_get_contents($sarif))['runs'][5];
        $this->assertSame('semgrep-config', $run['tool']['driver']['name']);
        $this->assertSame(['error', 'warning'], array_column($run['results'], 'level'));
        $this->assertSame(['uri' => 'Dockerfile', 'uriBaseId' => '%SRCROOT%'], $run['results'][0]['locations'][0]['physicalLocation']['artifactLocation']);
        $this->assertStringNotContainsString('canary', $result['stdout'] . file_get_contents($json) . file_get_contents($sarif));
    }

    #[Test]
    public function countsAConfigurationFileSemgrepDidNotReadAsIncomplete(): void
    {
        $unparsed = str_replace('"errors":[]', '"errors":[{"code":3,"level":"warn","type":"Other syntax error","message":"error-canary","path":".github/workflows/ci.yml"}]', self::semgrep([], ['.github/workflows/ci.yml', 'composer.json']));
        $this->configurationScan($unparsed, 0, ['.github/workflows/ci.yml' => "on: [push\n"]);
        $json = $this->directory . '/out/evidence.json';
        $result = $this->scan(['json' => $json]);

        $this->assertSame(2, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertMatchesRegularExpression('/^  semgrep-config +1\.188\.0 +error +- +-$/m', $result['stdout']);
        $this->assertStringContainsString("Notes:\n  semgrep-config: the tool gave no admissible report: it failed, or its output was malformed, partial or over its limit.\n", $result['stdout']);
        $this->assertSame(['incomplete:semgrep-config:error'], $this->decode((string) file_get_contents($json))['decision']['reasons']);
        $this->assertStringNotContainsString('canary', $result['stdout'] . $result['stderr'] . file_get_contents($json));

        // A Dockerfile the report does not list as scanned: no rule read it, so nothing is known about it.
        $this->configurationScan(self::semgrep([], ['.github/workflows/ci.yml', 'composer.json']), 0, ['.github/workflows/ci.yml' => "on: push\n", 'Dockerfile' => "FROM php\n"]);
        $skipped = $this->scan(['json' => $json]);
        $this->assertSame(2, $skipped['exitCode'], $skipped['stdout'] . $skipped['stderr']);
        $this->assertSame(['incomplete:semgrep-config:error'], $this->decode((string) file_get_contents($json))['decision']['reasons']);
    }

    #[Test]
    public function doesNotStartTheConfigurationScanOnAFileNameItCannotReport(): void
    {
        $this->configurationScan(self::semgrep([], ['composer.json']), 0, ['docker files/Dockerfile' => "FROM php:8.4-cli\n"]);
        $result = $this->scan();

        $this->assertSame(2, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertMatchesRegularExpression('/^  semgrep-config +1\.188\.0 +error +- +-$/m', $result['stdout']);
        $this->assertStringContainsString("  semgrep-config: A configuration file has a name outside the characters A-Z a-z 0-9 . _ + @ - or starts with a hyphen.\n", $result['stdout']);
        $this->assertNotContains('semgrep-config', $this->started());
        $this->assertContains('semgrep', $this->started());
    }

    #[Test]
    public function refusesAConfigurationScanVersionItCannotInterpret(): void
    {
        $this->configurationScan(self::semgrep([], ['composer.json']));
        $this->configured['semgrep-config'] = '1.187.0';
        $result = $this->scan();

        $this->assertSame(2, $result['exitCode']);
        $this->assertStringContainsString('The configuration pins a version of semgrep-config this command does not support: Semgrep, a stable 1.x release from 1.188.0 is required.', $result['stderr']);
        $this->assertSame([], $this->started());
    }

    #[Test]
    public function openGrepIsExplicitAndAnIgnoredFindingStillBlocks(): void
    {
        $this->configured = ['opengrep' => '2.2.0', 'opengrep-config' => '2.2.0'];
        $this->required = array_keys($this->configured);
        $match = $this->match('HIGH');
        $match['extra']['is_ignored'] = true;
        $this->tool('opengrep', str_replace('1.188.0', '2.2.0', self::semgrep([$match])));
        $this->tool('opengrep-config', str_replace('1.188.0', '2.2.0', self::semgrep([], ['composer.json'])));
        $json = $this->directory . '/out/evidence.json';
        $result = $this->scan(['json' => $json]);

        $this->assertSame(1, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertSame(['opengrep', 'opengrep-config'], $this->started());
        $this->assertStringNotContainsString('--metrics=off', $this->logged('opengrep', 'arguments'));
        $this->assertStringContainsString('--scan-unknown-extensions', $this->logged('opengrep-config', 'arguments'));
        $this->assertStringContainsString('BLOCK  opengrep:', $result['stdout']);
        $evidence = $this->decode((string) file_get_contents($json));
        $this->assertSame(['opengrep', 'opengrep-config'], array_column($evidence['reports'], 'provider'));
        $this->assertSame('opengrep', $evidence['reports'][0]['findings'][0]['provider']);
    }

    #[Test]
    public function openGrepDoesNotSubstituteForAnUnavailableRequiredSemgrep(): void
    {
        $this->configured = ['opengrep' => '2.2.0', 'semgrep' => '1.188.0'];
        $this->required = array_keys($this->configured);
        $this->tool('opengrep', str_replace('1.188.0', '2.2.0', self::semgrep([])));
        unlink($this->directory . '/semgrep');
        $result = $this->scan();
        $this->assertSame(2, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertSame(['opengrep'], $this->started());
        $this->assertStringContainsString('semgrep: the executable was not admitted', $result['stdout']);
    }

    #[Test]
    public function leavesOutAnOptionalProviderThatIsNotInstalled(): void
    {
        $this->required = ['composer-audit', 'composer-audit-toolchain', 'gitleaks', 'psalm-taint'];
        unlink($this->directory . '/semgrep');
        $json = $this->directory . '/out/evidence.json';
        $result = $this->scan(['json' => $json]);

        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertMatchesRegularExpression('/^  semgrep +1\.188\.0 +not run +- +-$/m', $result['stdout']);
        $this->assertStringContainsString("Notes:\n  semgrep: optional provider not run: its configured executable is not installed.\n", $result['stdout']);
        $this->assertStringContainsString("\nResult: passed. Every required provider completed and no finding blocks.\n", $result['stdout']);
        $this->assertSame(['composer-audit', 'composer-audit-toolchain', 'gitleaks', 'psalm-taint'], array_column($this->decode((string) file_get_contents($json))['reports'], 'provider'));
    }

    #[Test]
    public function holdsAnInstalledOptionalProviderToTheSameRules(): void
    {
        $this->required = ['composer-audit'];
        $this->tool('semgrep', self::semgrep([$this->match('HIGH')]), 1);
        $blocking = $this->scan();
        $this->assertSame(1, $blocking['exitCode'], $blocking['stdout'] . $blocking['stderr']);
        $this->assertStringContainsString("\nResult: failed. 1 finding(s) block.\n", $blocking['stdout']);

        $this->tool('semgrep', '', 2, 'stderr-canary');
        $failing = $this->scan();
        $this->assertSame(2, $failing['exitCode']);
        $this->assertMatchesRegularExpression('/^  semgrep +1\.188\.0 +error +- +-$/m', $failing['stdout']);

        // A broken link is an installation that went wrong, not a tool that was never installed.
        unlink($this->directory . '/semgrep');
        symlink($this->directory . '/missing', $this->directory . '/semgrep');
        $broken = $this->scan();
        $this->assertSame(2, $broken['exitCode']);
        $this->assertMatchesRegularExpression('/^  semgrep +1\.188\.0 +unavailable +- +-$/m', $broken['stdout']);
    }

    #[Test]
    public function runsTheSelectedProvidersOnlyAndCountsARequiredOneLeftOutAsMissing(): void
    {
        $json = $this->directory . '/out/evidence.json';
        $result = $this->scan(['only' => 'gitleaks', 'json' => $json]);

        $this->assertSame(2, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertSame(['gitleaks'], $this->started());
        $this->assertMatchesRegularExpression('/^  gitleaks +8\.30\.1 +complete +0 +0$/m', $result['stdout']);
        $this->assertMatchesRegularExpression('/^  semgrep +1\.188\.0 +not run +- +-$/m', $result['stdout']);
        $this->assertSame(4, substr_count($result['stdout'], ': required provider left out by --only; the result is incomplete.'));
        $this->assertStringContainsString("\nResult: incomplete. 4 required or selected control(s) did not complete; 0 finding(s) block.\n", $result['stdout']);
        $this->assertSame(
            ['missing:composer-audit', 'missing:composer-audit-toolchain', 'missing:psalm-taint', 'missing:semgrep'],
            $this->decode((string) file_get_contents($json))['decision']['reasons'],
        );
    }

    #[Test]
    public function passesASelectionThatHoldsEveryRequiredProvider(): void
    {
        $this->required = ['gitleaks', 'semgrep'];
        $result = $this->scan(['only' => 'semgrep,gitleaks,semgrep']);

        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertSame(['gitleaks', 'semgrep'], $this->started());
        $this->assertSame(3, substr_count($result['stdout'], ': optional provider left out by --only.'));
        $this->assertStringContainsString("\nResult: passed. Every required provider completed and no finding blocks.\n", $result['stdout']);
    }

    #[Test]
    public function runsAnOptionalProviderThatIsSelectedEvenWhenItIsNotInstalled(): void
    {
        $this->required = ['gitleaks'];
        unlink($this->directory . '/semgrep');
        $result = $this->scan(['only' => 'gitleaks,semgrep']);

        $this->assertSame(2, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertMatchesRegularExpression('/^  semgrep +1\.188\.0 +unavailable +- +-$/m', $result['stdout']);
    }

    #[Test]
    public function refusesASelectionTheConfigurationDoesNotHold(): void
    {
        $this->required = ['gitleaks'];
        $this->entries['semgrep'] = ['id' => 'psalm-taint-disabled'];
        $result = $this->scan(['only' => 'gitleaks,sonar']);

        $this->assertSame(2, $result['exitCode']);
        $this->assertSame('', $result['stdout']);
        $this->assertStringContainsString('The configuration names a provider this command does not run. Supported: composer-audit, composer-audit-toolchain, gitleaks, psalm-taint, semgrep, semgrep-config, opengrep, opengrep-config.', $result['stderr']);

        $this->entries = [];
        $unknown = $this->scan(['only' => 'gitleaks,sonar']);
        $this->assertSame(2, $unknown['exitCode']);
        $this->assertSame('', $unknown['stdout']);
        $this->assertStringContainsString('--only names a provider the configuration does not hold.', $unknown['stderr']);
        $this->assertSame([], $this->started());
    }

    #[Test]
    #[DataProvider('unsupportedVersions')]
    public function refusesAToolVersionItCannotInterpret(string $id, string $version, string $release): void
    {
        $this->entries[$id] = ['version' => $version];
        $result = $this->scan();

        $this->assertSame(2, $result['exitCode']);
        $this->assertSame('', $result['stdout']);
        $this->assertStringContainsString(\sprintf('The configuration pins a version of %s this command does not support: %s is required.', $id, $release), $result['stderr']);
        $this->assertSame([], $this->started());
        $this->assertSame([], $this->entries($this->temporary));
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function unsupportedVersions(): iterable
    {
        yield 'Composer without --abandoned' => ['composer-audit', '2.7.9', 'Composer, a stable 2.x release from 2.8.0'];
        yield 'Composer long-term line for the toolchain' => ['composer-audit-toolchain', '2.2.33', 'Composer, a stable 2.x release from 2.8.0'];
        yield 'Gitleaks without several allowlists' => ['gitleaks', '8.24.3', 'Gitleaks, a stable 8.x release from 8.25.0'];
        yield 'Psalm 5' => ['psalm-taint', '5.26.1', 'Psalm, a stable 6.x release'];
        yield 'Semgrep before its minimum' => ['semgrep', '1.187.0', 'Semgrep, a stable 1.x release from 1.188.0'];
        yield 'Semgrep pre-release' => ['semgrep', '1.189.0rc1', 'Semgrep, a stable 1.x release from 1.188.0'];
    }

    #[Test]
    #[DataProvider('invalidArguments')]
    public function rejectsArgumentsThatAreNotItsOptionsOnceEach(string $case): void
    {
        $this->configure();
        $arguments = $this->arguments();
        $arguments = match ($case) {
            'none' => [],
            'positional' => array_map(static fn(string $argument): string => substr($argument, (int) strpos($argument, '=') + 1), $arguments),
            'missing' => \array_slice($arguments, 1),
            'duplicate' => [...$arguments, $arguments[0]],
            'unknown' => [...$arguments, '--baseline=known.json'],
            'flag' => [...$arguments, '--json'],
            'uppercase digest' => $this->arguments(['config-sha256' => str_repeat('A', 64)]),
            'short revision' => $this->arguments(['revision' => 'abc123']),
            'unknown state' => $this->arguments(['state' => 'unknown']),
            'empty selection' => $this->arguments(['only' => '']),
            'selection with an empty name' => $this->arguments(['only' => 'gitleaks,']),
            'selection with an uppercase name' => $this->arguments(['only' => 'Gitleaks']),
            'empty report file' => $this->arguments(['sarif' => '']),
        };
        $result = $this->kcode(['security:scan', ...$arguments]);

        $this->assertSame(2, $result['exitCode']);
        $this->assertStringContainsString('Invalid arguments; see kcode security:scan --help.', $result['stderr']);
        $this->assertSame('', $result['stdout']);
        $this->assertSame([], $this->started());
    }

    /** @return iterable<string, array{string}> */
    public static function invalidArguments(): iterable
    {
        foreach ([
            'none', 'positional', 'missing', 'duplicate', 'unknown', 'flag', 'uppercase digest', 'short revision', 'unknown state',
            'empty selection', 'selection with an empty name', 'selection with an uppercase name', 'empty report file',
        ] as $case) {
            yield $case => [$case];
        }
    }

    #[Test]
    #[DataProvider('untrustedDocuments')]
    public function refusesAConfigurationOrAPolicyItCannotAdmit(string $case): void
    {
        $this->configure();
        $overrides = match ($case) {
            'configuration digest of other bytes' => ['config-sha256' => str_repeat('0', 64)],
            'policy digest of other bytes' => ['policy-sha256' => str_repeat('0', 64)],
            'configuration file missing' => ['config' => $this->directory . '/missing.json'],
            'configuration is a directory' => ['config' => $this->directory . '/out', 'config-sha256' => hash('sha256', '')],
            'policy that is not canonical' => $this->document('policy', "{\n  \"minimum_blocking_severity\": \"high\",\n  \"schema_version\": \"1.0\"\n}\n"),
            'policy with an unknown threshold' => $this->document('policy', '{"minimum_blocking_severity":"severe","schema_version":"1.0"}'),
            'configuration without a required provider' => $this->document('config', '{"schema_version":"1.0","required":[],"providers":[]}'),
            'configuration over the size limit' => $this->document('config', file_get_contents($this->directory . '/config.json') . str_repeat(' ', 65_536)),
        };
        $result = $this->scan($overrides, [], false);

        $this->assertSame(2, $result['exitCode']);
        $this->assertSame('', $result['stdout']);
        $this->assertStringContainsString('The configuration or the policy was not admitted: each file must exist, hold at most 64 KiB, match its SHA-256 and follow its schema.', $result['stderr']);
        $this->assertSame([], $this->started());
    }

    /** @return iterable<string, array{string}> */
    public static function untrustedDocuments(): iterable
    {
        foreach ([
            'configuration digest of other bytes', 'policy digest of other bytes', 'configuration file missing', 'configuration is a directory',
            'policy that is not canonical', 'policy with an unknown threshold', 'configuration without a required provider', 'configuration over the size limit',
        ] as $case) {
            yield $case => [$case];
        }
    }

    #[Test]
    public function refusesAReportFileItCannotReplaceBeforeAnyToolStarts(): void
    {
        $out = $this->directory . '/out';
        symlink($out . '/target.json', $out . '/link.json');
        foreach ([
            [['json' => $out], '--json must name a file in an existing directory, not a directory or a symbolic link.'],
            [['json' => $out . '/link.json'], '--json must name a file in an existing directory, not a directory or a symbolic link.'],
            [['sarif' => $out . '/missing/scan.sarif'], '--sarif must name a file in an existing directory, not a directory or a symbolic link.'],
            [['json' => $out . '/report', 'sarif' => $out . '/report'], '--json and --sarif must name different files.'],
        ] as [$options, $message]) {
            $result = $this->scan($options);

            $this->assertSame(2, $result['exitCode']);
            $this->assertSame('', $result['stdout']);
            $this->assertStringContainsString($message, $result['stderr']);
        }
        $this->assertSame([], $this->started());
        $this->assertSame(['link.json'], $this->entries($out));
    }

    #[Test]
    public function saysSoWhenAReportFileCannotBeWritten(): void
    {
        if (0 === posix_getuid()) {
            $this->markTestSkipped('A read-only directory does not stop the superuser.');
        }
        chmod($this->directory . '/out', 0o500);
        $result = $this->scan(['json' => $this->directory . '/out/evidence.json']);
        chmod($this->directory . '/out', 0o700);

        $this->assertSame(2, $result['exitCode']);
        $this->assertStringContainsString("\nResult: passed.", $result['stdout']);
        $this->assertStringContainsString('A report file could not be written; the result above is not recorded.', $result['stderr']);
        $this->assertStringNotContainsString('Warning', $result['stdout'] . $result['stderr']);
        $this->assertSame([], $this->entries($this->directory . '/out'));
    }

    #[Test]
    public function saysSoWhenItCannotPrepareTheRun(): void
    {
        $result = $this->scan([], ['TMPDIR' => $this->directory . '/missing']);

        $this->assertSame(2, $result['exitCode']);
        $this->assertSame('', $result['stdout']);
        $this->assertStringContainsString('The scan could not be run; verify the project root, the temporary directory and the supplied values.', $result['stderr']);
        $this->assertStringNotContainsString('Warning', $result['stderr']);
        $this->assertSame([], $this->started());
    }

    #[Test]
    public function refusesToRunThroughTheContainer(): void
    {
        $this->configure();
        $result = $this->kcode(['--docker', 'security:scan', ...$this->arguments()]);

        $this->assertSame(2, $result['exitCode']);
        $this->assertStringContainsString('security:scan runs on the trusted host only; pass --no-docker.', $result['stderr']);
        $this->assertSame([], $this->started());
    }

    #[Test]
    public function requiresAComposerProject(): void
    {
        $this->configure();
        $result = $this->kcode(['security:scan', ...$this->arguments()], \dirname($this->projectRoot));

        $this->assertSame(2, $result['exitCode']);
        $this->assertStringContainsString('No Composer project found: run inside a directory tree that has a valid composer.json.', $result['stderr']);
        $this->assertSame([], $this->started());
    }

    #[Test]
    public function namesTheWrongSettingOfTheProject(): void
    {
        file_put_contents($this->projectRoot . '/devkit.php', "<?php\n\nreturn ['tools' => ['infection/infection']];\n");
        $result = $this->scan();

        $this->assertSame(2, $result['exitCode']);
        $this->assertStringContainsString('Invalid devkit.php key "tools[0]": Expected string, got integer.', $result['stderr']);
        $this->assertStringNotContainsString('No Composer project found', $result['stderr']);
        $this->assertSame([], $this->started());
    }

    #[Test]
    public function namesTheManifestThatItCannotRead(): void
    {
        if (0 === posix_getuid()) {
            $this->markTestSkipped('The superuser reads every file.');
        }
        $this->configure();
        chmod($this->projectRoot . '/composer.json', 0o000);
        $result = $this->scan();

        $this->assertSame(
            [2, '', "✗ Cannot read \"{$this->projectRoot}/composer.json\". Check filesystem permissions.\n"],
            [$result['exitCode'], $result['stdout'], $result['stderr']],
        );
        $this->assertSame([], $this->started());
    }

    #[Test]
    #[DataProvider('unusableManifests')]
    public function refusesAProjectWhoseManifestIsNotValidJson(string $manifest): void
    {
        $this->configurationScan(self::semgrep([], ['composer.json']));
        file_put_contents($this->projectRoot . '/composer.json', $manifest);
        $result = $this->scan();

        $this->assertSame(2, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertSame('', $result['stdout']);
        $this->assertStringContainsString('No Composer project found: run inside a directory tree that has a valid composer.json.', $result['stderr']);
        $this->assertStringNotContainsString('Exception', $result['stderr']);
        $this->assertSame([], $this->started());
    }

    /** @return iterable<string, array{string}> */
    public static function unusableManifests(): iterable
    {
        yield 'cut short' => ['{"name": "kariricode/demo", "config": {"secure-http": false,'];
        yield 'empty file' => [''];
        yield 'text' => ['name = kariricode/demo'];
        yield 'a string' => ['"kariricode/demo"'];
        yield 'null' => ['null'];
    }

    #[Test]
    public function startsNoToolWhenItCannotGiveThemThisPhp(): void
    {
        // The launcher reads its code, the project and the workspace, and not the PHP executable it gives the tools.
        $result = $this->scan([], $this->withUnreadable(PHP_BINARY));

        $this->assertSame(2, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertSame('', $result['stdout']);
        $this->assertStringContainsString('The scan could not be run; verify the project root, the temporary directory and the supplied values.', $result['stderr']);
        $this->assertSame([], $this->started());
        $this->assertSame([], $this->entries($this->temporary));
    }

    /**
     * @param array<string, string> $overrides
     * @param array<string, string> $environment
     * @return array{exitCode: int, stdout: string, stderr: string}
     */
    private function scan(array $overrides = [], array $environment = [], bool $configure = true): array
    {
        if ($configure) {
            $this->configure();
        }

        return $this->kcode(['security:scan', ...$this->arguments($overrides)], null, $environment + ['TMPDIR' => $this->temporary]);
    }

    /**
     * @param array<string, string> $overrides
     * @return list<string>
     */
    private function arguments(array $overrides = []): array
    {
        $options = array_replace([
            'config' => $this->directory . '/config.json',
            'config-sha256' => (string) hash_file('sha256', $this->directory . '/config.json'),
            'policy' => $this->directory . '/policy.json',
            'policy-sha256' => (string) hash_file('sha256', $this->directory . '/policy.json'),
            'revision' => self::REVISION,
            'source-sha256' => self::SOURCE,
            'state' => 'clean',
        ], $overrides);

        return array_map(static fn(string $name, string $value): string => "--{$name}={$value}", array_keys($options), array_values($options));
    }

    /** Writes the owner configuration for the stand-in tools as they are now. */
    private function configure(): void
    {
        $providers = [];
        foreach ($this->configured as $id => $version) {
            $path = $this->directory . '/' . $id;
            $providers[] = array_replace([
                'id' => $id, 'version' => $version, 'path' => $path,
                'sha256' => is_file($path) ? (string) hash_file('sha256', $path) : str_repeat('0', 64),
                'timeout_ms' => 20_000, 'output_bytes' => 1_048_576,
            ], $this->entries[$id] ?? []);
        }
        $record = ['schema_version' => null === $this->transport ? '1.0' : '1.1', 'required' => $this->required ?? array_column($providers, 'id'), 'providers' => $providers];
        if (null !== $this->transport) {
            $record['composer_transport'] = $this->transport;
        }
        file_put_contents($this->directory . '/config.json', json_encode(
            $record,
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES,
        ));
    }

    /**
     * Another owner document with its own digest, in place of the one the run would be given.
     * @return array<string, string>
     */
    private function document(string $name, string $bytes): array
    {
        $path = $this->directory . '/other-' . $name . '.json';
        file_put_contents($path, $bytes);

        return [$name => $path, $name . '-sha256' => hash('sha256', $bytes)];
    }

    /** A protected executable that records how it was started, then answers like the tool. */
    private function tool(string $id, string $stdout, int $exitCode = 0, string $stderr = '', string $before = ':'): void
    {
        $path = $this->directory . '/' . $id;
        file_put_contents($path, \sprintf(
            <<<'SH'
                #!/bin/sh
                printf '%%s|%%s|%%s|%%s|%%s|%%s\n' "$PATH" "$HOME" "$COMPOSER_HOME" "$COMPOSER_ROOT_VERSION" "${KCODE_TEST_CANARY-unset}${COMPOSER_AUTH-}" "$PWD" > %1$s.environment
                printf '%%s|%%s|%%s|%%s|%%s|%%s\n' "${http_proxy-unset}" "${https_proxy-unset}" "${HTTPS_PROXY-unset}" "${NO_PROXY-unset}" "${COMPOSER_AUTH-unset}" "${CURL_CA_BUNDLE-unset}" > %1$s.transport
                printf '%%s\n' "$@" > %1$s.arguments
                [ -L "${PATH%%%%:*}/php" ] && [ -d "$HOME" ] && [ -d "$COMPOSER_HOME" ] && echo ready > %1$s.workspace
                %5$s
                printf '%%s' %2$s
                printf '%%s' %3$s >&2
                exit %4$d

                SH,
            escapeshellarg($this->directory . '/log/' . $id),
            escapeshellarg($stdout),
            escapeshellarg($stderr),
            $exitCode,
            $before,
        ));
        chmod($path, 0o700);
    }

    private function logged(string $id, string $record): string
    {
        return (string) file_get_contents($this->directory . '/log/' . $id . '.' . $record);
    }

    /** @return list<string> Providers whose stand-in was started, in byte order */
    private function started(): array
    {
        $started = [];
        foreach ($this->entries($this->directory . '/log') as $entry) {
            if (str_ends_with($entry, '.environment')) {
                $started[] = substr($entry, 0, -\strlen('.environment'));
            }
        }
        sort($started, SORT_STRING);

        return $started;
    }

    /** @return list<string> */
    private function entries(string $directory): array
    {
        return array_values(array_diff((array) scandir($directory), ['.', '..']));
    }

    private function policy(string $threshold): string
    {
        return json_encode(['minimum_blocking_severity' => $threshold, 'schema_version' => '1.0'], JSON_THROW_ON_ERROR);
    }

    /**
     * @param list<array<string, mixed>> $results
     * @param list<string> $scanned
     */
    private static function semgrep(array $results, array $scanned = ['src/Page.php']): string
    {
        return json_encode(
            ['version' => '1.188.0', 'results' => $results, 'errors' => [], 'paths' => ['scanned' => $scanned], 'skipped_rules' => []],
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES,
        );
    }

    /**
     * Adds the configuration scan to the configured providers, with a stand-in Semgrep that gives this report.
     * @param array<string, string> $files Configuration files the project gains
     */
    private function configurationScan(string $report, int $exitCode = 0, array $files = []): void
    {
        foreach ($files as $file => $content) {
            if (! is_dir(\dirname($this->projectRoot . '/' . $file))) {
                mkdir(\dirname($this->projectRoot . '/' . $file), 0o700, true);
            }
            file_put_contents($this->projectRoot . '/' . $file, $content);
        }
        $this->configured = self::VERSIONS + ['semgrep-config' => '1.188.0'];
        $this->tool('semgrep-config', $report, $exitCode);
    }

    /** @return array<string, mixed> */
    private function configurationMatch(string $rule, string $path, int $line, string $severity, string $weakness): array
    {
        return [
            'check_id' => $rule, 'path' => $path,
            'start' => ['line' => $line, 'col' => 1, 'offset' => 40], 'end' => ['line' => $line, 'col' => 12, 'offset' => 51],
            'extra' => ['message' => 'message-canary', 'lines' => 'lines-canary', 'severity' => $severity, 'metadata' => ['cwe' => $weakness . ': title-canary', 'confidence' => 'HIGH']],
        ];
    }

    /** @return array<string, mixed> */
    private function match(string $severity): array
    {
        return [
            'check_id' => 'kcode.php.eval-of-dynamic-code', 'path' => 'src/Page.php',
            'start' => ['line' => 5, 'col' => 1, 'offset' => 40], 'end' => ['line' => 5, 'col' => 12, 'offset' => 51],
            'extra' => ['message' => 'message-canary', 'lines' => 'lines-canary', 'severity' => $severity, 'metadata' => ['cwe' => 'CWE-95: Eval Injection', 'confidence' => 'MEDIUM']],
        ];
    }

    private function issue(string $root): string
    {
        return json_encode([[
            'severity' => 'error', 'line_from' => 5, 'line_to' => 5, 'type' => 'TaintedHtml', 'message' => 'message-canary',
            'file_name' => 'src/Page.php', 'file_path' => $root . '/src/Page.php', 'snippet' => 'snippet-canary', 'selected_text' => 'selected-canary',
            'from' => 40, 'to' => 51, 'snippet_from' => 35, 'snippet_to' => 52, 'column_from' => 6, 'column_to' => 12,
            'shortcode' => 245, 'error_level' => -1, 'taint_trace' => [['label' => 'trace-canary']],
        ]], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }

    /** @return array<string, mixed> */
    private function decode(string $json): array
    {
        /** @var array<string, mixed> */
        return json_decode($json, true, 32, JSON_THROW_ON_ERROR);
    }
}
