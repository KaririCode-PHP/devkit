<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Integration;

use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;

use KaririCode\Devkit\Command\AbstractSecurityScanCommand;
use KaririCode\Devkit\Command\AdmittedApplicationScan;
use KaririCode\Devkit\Command\SecurityDastCommand;
use KaririCode\Devkit\Tests\Integration\Support\KcodeTestCase;
use KaririCode\Devkit\ValueObject\Refusal;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/**
 * CLI contract of `security:dast` with a stand-in launcher in place of ZAP: nothing here sends a request.
 * A real ZAP release is exercised by tests/security-dast-real.php.
 */
#[CoversClass(AbstractSecurityScanCommand::class)]
#[CoversClass(AdmittedApplicationScan::class)]
#[CoversClass(Refusal::class)]
#[CoversClass(SecurityDastCommand::class)]
final class SecurityDastCommandTest extends KcodeTestCase
{
    private const string ORIGIN = 'http://127.0.0.1:8080';
    private const string POLICY = '{"minimum_blocking_severity":"high","schema_version":"1.0"}';
    private const string AUTHORIZATION = '{"authorized_targets":["http://127.0.0.1:8080"],"schema_version":"1.0"}';

    private string $directory;
    private string $tool;
    private string $policy;
    private string $authorization;

    protected function setUp(): void
    {
        if ('Linux' !== PHP_OS_FAMILY) {
            $this->markTestSkipped('The pinned provider path supports Linux only.');
        }
        parent::setUp();
        $this->directory = \dirname($this->projectRoot) . '/dast';
        foreach (['', '/zap', '/zap/lib', '/zap/plugin', '/log', '/out'] as $path) {
            mkdir($this->directory . $path);
            // The modes are set whatever the umask of the test run is.
            chmod($this->directory . $path, 0o755);
        }
        file_put_contents($this->directory . '/zap/zap-2.17.1.jar', 'program');
        chmod($this->directory . '/zap/zap-2.17.1.jar', 0o644);
        $this->tool = $this->directory . '/zap/zap.sh';
        $this->policy = $this->directory . '/policy.json';
        $this->authorization = $this->directory . '/authorization.json';
        file_put_contents($this->policy, self::POLICY);
        file_put_contents($this->authorization, self::AUTHORIZATION);
        $this->standIn($this->report([$this->alert('10112', '0', '2', '-1', [['POST', '/login', 'session']])]), 0);
    }

    #[Test]
    public function printsItsUsageWithoutAProjectOrATool(): void
    {
        $result = $this->kcode(['security:dast', '--help'], \dirname($this->projectRoot));

        $this->assertSame(0, $result['exitCode']);
        $this->assertStringContainsString('security:dast --target=http://127.0.0.1:<port>', $result['stdout']);
        $this->assertStringContainsString('run this only against a disposable copy that holds no real data', $result['stdout']);
        $this->assertStringContainsString('Only this command starts an active scan, and only against the target', $result['stdout']);
        $this->assertStringContainsString('Exit codes: 0 scan complete and no finding blocks', $result['stdout']);
    }

    #[Test]
    public function passesAnApplicationWithoutBlockingFindingsAndBindsTheEvidenceToTheTarget(): void
    {
        $result = $this->dast(['json' => $this->directory . '/out/evidence.json']);

        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertSame('', $result['stderr']);
        $this->assertStringStartsWith(
            'Active scan of ' . self::ORIGIN . "\n  Target SHA-256: " . hash('sha256', self::ORIGIN) . "\n  Authorization SHA-256: " . hash('sha256', self::AUTHORIZATION) . "\n\n",
            $result['stdout'],
        );
        $this->assertStringContainsString('Security scan of revision ' . str_repeat('a', 40) . ' (clean)', $result['stdout']);
        $this->assertMatchesRegularExpression('/^  zap-dast +2\.17\.1 +complete +1 +0$/m', $result['stdout']);
        $this->assertStringContainsString('  allow  zap-dast: 10112 in control POST:/login@session (severity info)', $result['stdout']);
        $this->assertStringContainsString('Result: passed.', $result['stdout']);

        $bytes = (string) file_get_contents($this->directory . '/out/evidence.json');
        $evidence = $this->evidence($bytes);
        $this->assertStringContainsString('Evidence SHA-256: ' . hash('sha256', $bytes), $result['stdout']);
        $this->assertSame(hash('sha256', self::ORIGIN), $evidence['context']['source_sha256']);
        $this->assertSame(str_repeat('a', 40), $evidence['context']['revision']);
        $this->assertFalse($evidence['context']['dirty']);
        $this->assertSame(['passed' => true, 'reasons' => []], $evidence['decision']);
        $this->assertSame(['zap-dast', '2.17.1', 'complete'], [$evidence['reports'][0]['provider'], $evidence['reports'][0]['version'], $evidence['reports'][0]['status']]);
        $this->assertSame(hash_file('sha256', $this->tool), $evidence['reports'][0]['sha256']);

        $arguments = $this->arguments();
        $this->assertCount(16, $arguments);
        $this->assertMatchesRegularExpression('~\A/.+/kcode-dast-[0-9a-f]{16}/zap\z~', $arguments[3]);
        $workspace = \dirname($arguments[3]);
        $this->assertMatchesRegularExpression('/\A[1-9][0-9]{3,4}\z/', $arguments[7]);
        $this->assertNotSame('8080', $arguments[7]);
        $this->assertSame([
            '-cmd', '-silent', '-dir', $workspace . '/zap', '-host', '127.0.0.1', '-port', $arguments[7], '-config', 'api.enabled=false',
            '-config', 'oast.callback.localaddr=127.0.0.1', '-config', 'oast.callback.remoteaddr=127.0.0.1', '-autorun', $workspace . '/plan.yaml',
        ], $arguments);
        // The plan ZAP was handed restricts the scan to the target, and has it write its report into the private directory.
        $plan = json_decode((string) file_get_contents($this->directory . '/log/plan.yaml'), true, 16, JSON_THROW_ON_ERROR);
        $this->assertIsArray($plan);
        $this->assertSame([self::ORIGIN . '/'], $plan['env']['contexts'][0]['urls']);
        $this->assertSame(['^(?!http://127\.0\.0\.1:8080(?:/.*)?$).*$'], $plan['env']['contexts'][0]['excludePaths']);
        $this->assertSame(['template' => 'traditional-json', 'reportDir' => $workspace, 'reportFile' => 'report.json'], $plan['jobs'][4]['parameters']);
        $this->assertDirectoryDoesNotExist($workspace);
        // No container engine takes part: the Docker stand-in of the test project was never started.
        $this->assertSame('', $this->dockerCalls());
    }

    #[Test]
    public function reportsAlertsUnderTheOwnerPolicyWithoutTheScannerText(): void
    {
        $this->standIn($this->report([
            $this->alert('40012', '3', '2', '79', [['GET', '/search?q=%3CscrIpt%3Ealert%281%29%3B%3C%2FscRipt%3E', 'q']]),
            $this->alert('40018', '3', '2', '89', [['GET', '/item?id=1%27', 'id'], ['GET', '/item?id=2-2', 'id']]),
            $this->alert('10038-1', '2', '3', '693', [['GET', '', ''], ['GET', '/', ''], ['GET', '/item?id=1', '']]),
            $this->alert('10010', '1', '2', '1004', [['POST', '/login', 'session']]),
            $this->alert('10104', '0', '2', '0', [['GET', '/go?to=item', 'Header User-Agent']]),
        ]), 0, 'log-canary', 'Automation plan succeeded! output-canary');
        $result = $this->dast(['state' => 'dirty', 'json' => $this->directory . '/out/evidence.json', 'sarif' => $this->directory . '/out/report.sarif']);

        $this->assertSame(1, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertSame('', $result['stderr']);
        $this->assertStringContainsString('(with uncommitted changes)', $result['stdout']);
        $this->assertStringContainsString('Findings: 6, of which 2 block', $result['stdout']);
        $this->assertStringContainsString('  BLOCK  zap-dast: 40012 in control GET:/search@q (severity high, CWE-79)', $result['stdout']);
        $this->assertStringContainsString('  BLOCK  zap-dast: 40018 in control GET:/item@id (severity high, CWE-89)', $result['stdout']);
        $this->assertStringContainsString('  allow  zap-dast: 10038-1 in control GET:/ (severity medium, CWE-693)', $result['stdout']);
        $this->assertStringContainsString('  allow  zap-dast: 10038-1 in control GET:/item (severity medium, CWE-693)', $result['stdout']);
        $this->assertStringContainsString('  allow  zap-dast: 10010 in control POST:/login@session (severity low, CWE-1004)', $result['stdout']);
        $this->assertStringContainsString('  allow  zap-dast: 10104 in control GET:/go@Header_User-Agent (severity info)', $result['stdout']);
        $this->assertStringContainsString('Result: failed. 2 finding(s) block.', $result['stdout']);

        $evidence = $this->evidence((string) file_get_contents($this->directory . '/out/evidence.json'));
        $this->assertFalse($evidence['decision']['passed']);
        $this->assertTrue($evidence['context']['dirty']);
        $this->assertCount(6, $evidence['reports'][0]['findings']);
        $this->assertSame(['other'], array_values(array_unique(array_column($evidence['reports'][0]['findings'], 'category'))));
        $this->assertSame(['control'], array_values(array_unique(array_column($evidence['reports'][0]['findings'], 'subject_kind'))));
        $confidences = array_column($evidence['reports'][0]['findings'], 'confidence', 'subject');
        $this->assertSame(['medium', 'high'], [$confidences['GET:/search@q'], $confidences['GET:/item']]);

        /** @var array{version: string, runs: list<array{tool: array{driver: array{name: string, version: string}}, results: list<array<string, mixed>>, properties: array<string, mixed>}>} $sarif */
        $sarif = json_decode((string) file_get_contents($this->directory . '/out/report.sarif'), true, 32, JSON_THROW_ON_ERROR);
        $this->assertSame('2.1.0', $sarif['version']);
        $this->assertSame(['zap-dast', '2.17.1'], [$sarif['runs'][0]['tool']['driver']['name'], $sarif['runs'][0]['tool']['driver']['version']]);
        $this->assertCount(6, $sarif['runs'][0]['results']);
        $this->assertSame(hash('sha256', self::ORIGIN), $sarif['runs'][0]['properties']['sourceSha256']);

        foreach ([$result['stdout'], (string) file_get_contents($this->directory . '/out/evidence.json'), (string) file_get_contents($this->directory . '/out/report.sarif')] as $output) {
            foreach (['canary', 'scrIpt', '%3C', 'id=1'] as $text) {
                $this->assertStringNotContainsString($text, $output, $text);
            }
        }

        file_put_contents($this->policy, '{"minimum_blocking_severity":"low","schema_version":"1.0"}');
        $this->assertStringContainsString('Findings: 6, of which 5 block', $this->dast()['stdout']);
    }

    #[Test]
    public function givesZapAnExplicitEnvironmentAndAPrivateDirectoryJavaAlsoUses(): void
    {
        $this->dast([], [
            'KCODE_TEST_CANARY' => 'inherited-canary', 'HTTP_PROXY' => 'http://inherited-canary', 'JAVA_HOME' => '/inherited-canary',
            'JAVA_TOOL_OPTIONS' => '-Dinherited=canary', 'ZAP_AUTH_HEADER_VALUE' => 'inherited-canary',
        ]);

        $environment = explode('|', trim((string) file_get_contents($this->directory . '/log/environment')));
        $this->assertCount(9, $environment);
        [$path, $home, $temporary, $java, $javaHome, $canary, $proxy, $header, $workingDirectory] = $environment;
        $this->assertSame(['/usr/bin:/bin', 'unset', 'unset', 'unset', 'unset'], [$path, $javaHome, $canary, $proxy, $header]);
        $workspace = \dirname($workingDirectory);
        $this->assertMatchesRegularExpression('~/kcode-dast-[0-9a-f]{16}\z~', $workspace);
        $this->assertSame([$workspace . '/home', $workspace . '/tmp', $workspace . '/work'], [$home, $temporary, $workingDirectory]);
        // Java reads neither HOME nor TMPDIR: its own options name the same private directories.
        $this->assertSame('-Duser.home=' . $workspace . '/home -Djava.io.tmpdir=' . $workspace . '/tmp -XX:-UsePerfData', $java);
        $this->assertStringStartsNotWith($this->projectRoot, $workingDirectory);
        $this->assertSame('', (string) file_get_contents($this->directory . '/log/files'));
        $this->assertSame("home\nplan.yaml\ntmp\nwork\nzap\n", (string) file_get_contents($this->directory . '/log/workspace'));
        $this->assertDirectoryDoesNotExist($workspace);

        mkdir($this->directory . '/java/bin', 0o755, true);
        file_put_contents($this->directory . '/java/bin/java', "#!/bin/sh\nexit 0\n");
        chmod($this->directory . '/java/bin/java', 0o755);
        $this->dast(['java-home' => $this->directory . '/java']);
        $this->assertSame($this->directory . '/java', explode('|', trim((string) file_get_contents($this->directory . '/log/environment')))[4]);
    }

    #[Test]
    public function stopsAScanThatIsNotDoneInTheTimeItIsGiven(): void
    {
        $this->standIn(null, 0, '', '', 'exec sleep 30');
        $started = hrtime(true);
        $result = $this->dast(['max-seconds' => '1', 'json' => $this->directory . '/out/evidence.json']);
        $seconds = (hrtime(true) - $started) / 1e9;

        $this->assertSame(2, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertLessThan(15.0, $seconds);
        $this->assertMatchesRegularExpression('/^  zap-dast +2\.17\.1 +timeout +- +-$/m', $result['stdout']);
        $this->assertStringContainsString('  zap-dast: ZAP exceeded the limit of 1 seconds and was stopped; the application received only part of the scan.', $result['stdout']);
        $this->assertStringContainsString('Result: incomplete. 1 required or selected control(s) did not complete; 0 finding(s) block.', $result['stdout']);
        $this->assertSame(['incomplete:zap-dast:timeout'], $this->evidence((string) file_get_contents($this->directory . '/out/evidence.json'))['decision']['reasons']);
        $this->assertDirectoryDoesNotExist(\dirname($this->arguments()[3]));
    }

    /** @param array<string, mixed>|string|null $report */
    #[Test]
    #[DataProvider('failingRuns')]
    public function reportsAScanItCannotTrustAsIncompleteWithoutTheToolOutput(array|string|null $report, int $exitCode, string $stderr, string $stdout = ''): void
    {
        $this->standIn($report, $exitCode, $stderr, $stdout);
        $result = $this->dast(['json' => $this->directory . '/out/evidence.json']);

        $this->assertSame(2, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertSame('', $result['stderr']);
        $this->assertMatchesRegularExpression('/^  zap-dast +2\.17\.1 +error +- +-$/m', $result['stdout']);
        $this->assertStringContainsString('  zap-dast: ZAP gave no admissible report: check that the application answers at the target, that Java 17 or newer is in /usr/bin or /bin or is named by --java-home', $result['stdout']);
        $this->assertStringNotContainsString('outside the authorized target', $result['stdout']);
        $this->assertStringContainsString('Result: incomplete. 1 required or selected control(s) did not complete; 0 finding(s) block.', $result['stdout']);
        $bytes = (string) file_get_contents($this->directory . '/out/evidence.json');
        $this->assertStringNotContainsString('canary', $result['stdout'] . $bytes);
        $evidence = $this->evidence($bytes);
        $this->assertSame(['incomplete:zap-dast:error'], $evidence['decision']['reasons']);
        $this->assertSame([], $evidence['reports'][0]['findings']);
    }

    /** @return iterable<string, array{0: array<string, mixed>|string|null, 1: int, 2: string, 3?: string}> */
    public static function failingRuns(): iterable
    {
        $alert = self::baseAlert('40018', '3', '2', '89', [['GET', '/item?id=1', 'id']]);

        yield 'target that does not answer' => [null, 1, '', "Automation plan failures:\n\tJob spider failed to access URL http://127.0.0.1:8080 : Connection refused output-canary"];
        yield 'plan that failed after the report was written' => [self::baseReport([$alert]), 1, 'log-canary'];
        yield 'plan that ended with a warning' => [self::baseReport([$alert]), 2, 'log-canary'];
        yield 'no Java' => [null, 127, '/usr/bin/env: java: No such file or directory log-canary'];
        yield 'plan that succeeded without a report' => [null, 0, '', 'Automation plan succeeded! output-canary'];
        yield 'report printed and not written' => [null, 0, '', json_encode(self::baseReport([$alert]), JSON_THROW_ON_ERROR)];
        yield 'empty report file' => ['', 0, ''];
        yield 'report that is no JSON' => ['<html>report-canary</html>', 0, ''];
        yield 'report of another release' => [[...self::baseReport([$alert]), '@version' => '2.16.1'], 0, ''];
        yield 'report without a site, when nothing was requested' => [[...self::baseReport([]), 'site' => []], 0, ''];
        yield 'alert with a risk ZAP does not have' => [self::baseReport([[...$alert, 'riskcode' => '9']]), 0, ''];
        yield 'alert without a request' => [self::baseReport([[...$alert, 'instances' => []]]), 0, ''];
    }

    #[Test]
    public function saysWhenZapReportedMoreThanCanBeListed(): void
    {
        // A request whose name does not fit a finding is not left out: the scan is incomplete, and says why.
        $this->standIn(self::baseReport([self::baseAlert('40018', '3', '2', '89', [['GET', '/' . str_repeat('a', 1021) . '?id=1', 'id']])]), 0);
        $result = $this->dast(['json' => $this->directory . '/out/evidence.json']);

        $this->assertSame(2, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertMatchesRegularExpression('/^  zap-dast +2\.17\.1 +error +- +-$/m', $result['stdout']);
        $this->assertStringContainsString('  zap-dast: ZAP reported more than can be listed: a report over 8 MiB or 10,000 findings', $result['stdout']);
        $this->assertStringNotContainsString('ZAP gave no admissible report', $result['stdout']);
        $this->assertStringNotContainsString('outside the authorized target', $result['stdout']);
        $evidence = $this->evidence((string) file_get_contents($this->directory . '/out/evidence.json'));
        $this->assertSame(['incomplete:zap-dast:error'], $evidence['decision']['reasons']);
        $this->assertSame([], $evidence['reports'][0]['findings']);
    }

    /** @param list<array<string, mixed>> $sites */
    #[Test]
    #[DataProvider('strayedScans')]
    public function discardsAReportThatNamesAnythingOutsideTheTarget(array $sites): void
    {
        $this->standIn(['@programName' => 'ZAP', '@version' => '2.17.1', 'site' => $sites], 0);
        $result = $this->dast(['json' => $this->directory . '/out/evidence.json']);

        $this->assertSame(2, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertMatchesRegularExpression('/^  zap-dast +2\.17\.1 +error +- +-$/m', $result['stdout']);
        $this->assertStringContainsString('  zap-dast: ZAP reported a site or a request outside the authorized target, so its result was discarded: something else may have been scanned.', $result['stdout']);
        $this->assertStringNotContainsString('ZAP gave no admissible report', $result['stdout']);
        $this->assertStringNotContainsString('80801', $result['stdout']);
        $evidence = $this->evidence((string) file_get_contents($this->directory . '/out/evidence.json'));
        $this->assertSame(['incomplete:zap-dast:error'], $evidence['decision']['reasons']);
        $this->assertSame([], $evidence['reports'][0]['findings']);
    }

    /** @return iterable<string, array{list<array<string, mixed>>}> */
    public static function strayedScans(): iterable
    {
        $own = ['@name' => self::ORIGIN, 'alerts' => [self::baseAlert('40018', '3', '2', '89', [['GET', '/item?id=1', 'id']])]];
        $stray = self::baseAlert('10038-1', '2', '3', '693', [['GET', '/', '']]);
        $stray['instances'][0]['uri'] = 'http://127.0.0.1:80801/';

        yield 'second site whose port starts like the target port' => [[$own, ['@name' => 'http://127.0.0.1:80801', 'alerts' => [$stray]]]];
        yield 'second site without an alert' => [[$own, ['@name' => 'http://127.0.0.1:80801', 'alerts' => []]]];
        yield 'request outside the target under the target site' => [[['@name' => self::ORIGIN, 'alerts' => [$stray]]]];
    }

    #[Test]
    public function reportsALauncherThatIsMissingOrDoesNotMatchItsDigest(): void
    {
        $wrongDigest = $this->dast(['zap-sha256' => str_repeat('0', 64), 'json' => $this->directory . '/out/evidence.json']);
        $this->assertSame(2, $wrongDigest['exitCode']);
        $this->assertMatchesRegularExpression('/^  zap-dast +2\.17\.1 +unavailable +- +-$/m', $wrongDigest['stdout']);
        $this->assertStringContainsString('  zap-dast: the ZAP launcher was not admitted: it is missing, not a canonical protected path, or its SHA-256 differs from --zap-sha256.', $wrongDigest['stdout']);
        $this->assertSame(['incomplete:zap-dast:unavailable'], $this->evidence((string) file_get_contents($this->directory . '/out/evidence.json'))['decision']['reasons']);
        $this->assertFileDoesNotExist($this->directory . '/log/arguments');

        $digest = (string) hash_file('sha256', $this->tool);
        unlink($this->tool);
        $missing = $this->dast(['zap-sha256' => $digest]);
        $this->assertSame(2, $missing['exitCode']);
        $this->assertStringContainsString('the ZAP launcher was not admitted', $missing['stdout']);
        $this->assertStringContainsString('Result: incomplete.', $missing['stdout']);
    }

    #[Test]
    #[DataProvider('invalidArguments')]
    public function rejectsArgumentsThatAreNotEveryOptionOnce(string $case): void
    {
        $options = $this->options();
        $arguments = match ($case) {
            'none' => [],
            'no target' => $this->options(['target' => null]),
            'no authorization' => $this->options(['authorization' => null]),
            'no authorization digest' => $this->options(['authorization-sha256' => null]),
            'no launcher' => $this->options(['zap' => null]),
            'no policy' => $this->options(['policy' => null]),
            'no state' => $this->options(['state' => null]),
            'target given twice' => [...$options, '--target=' . self::ORIGIN],
            'two targets' => [...$options, '--target=http://127.0.0.1:9090'],
            'unknown option' => [...$options, '--active=true'],
            'positional target' => [...$this->options(['target' => null]), self::ORIGIN],
            'option without a value' => [...$this->options(['target' => null]), '--target'],
            'empty target' => $this->options(['target' => '']),
            'authorization digest that is no SHA-256' => $this->options(['authorization-sha256' => 'sha256:' . hash('sha256', self::AUTHORIZATION)]),
            'relative launcher' => $this->options(['zap' => 'zap/zap.sh']),
            'launcher through a parent segment' => $this->options(['zap' => $this->directory . '/zap/../zap/zap.sh']),
            'launcher through a current segment' => $this->options(['zap' => $this->directory . '/zap/./zap.sh']),
            'launcher with an empty segment' => $this->options(['zap' => $this->directory . '/zap//zap.sh']),
            'no seconds' => $this->options(['max-seconds' => '0']),
            'seconds over the largest budget' => $this->options(['max-seconds' => '301']),
            'seconds with a unit' => $this->options(['max-seconds' => '60s']),
            'seconds with a leading zero' => $this->options(['max-seconds' => '060']),
            'relative Java home' => $this->options(['java-home' => 'java']),
            default => self::fail('Unknown case.'),
        };
        $result = $this->kcode(['security:dast', ...$arguments]);

        $this->assertSame(2, $result['exitCode'], $case);
        $this->assertSame('', $result['stdout']);
        $this->assertStringContainsString('Invalid arguments; see kcode security:dast --help.', $result['stderr']);
        $this->assertFileDoesNotExist($this->directory . '/log/arguments');
    }

    /** @return iterable<string, array{string}> */
    public static function invalidArguments(): iterable
    {
        $cases = [
            'none', 'no target', 'no authorization', 'no authorization digest', 'no launcher', 'no policy', 'no state', 'target given twice', 'two targets',
            'unknown option', 'positional target', 'option without a value', 'empty target', 'authorization digest that is no SHA-256', 'relative launcher',
            'launcher through a parent segment', 'launcher through a current segment', 'launcher with an empty segment',
            'no seconds', 'seconds over the largest budget', 'seconds with a unit', 'seconds with a leading zero', 'relative Java home',
        ];
        foreach ($cases as $case) {
            yield $case => [$case];
        }
    }

    #[Test]
    #[DataProvider('otherTargets')]
    public function refusesATargetThatIsNotALoopbackOriginBeforeAnyScan(string $target): void
    {
        // Even an authorization that lists it does not make another machine a target.
        file_put_contents($this->authorization, json_encode(['authorized_targets' => [$target], 'schema_version' => '1.0'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
        $result = $this->dast(['target' => $target]);

        $this->assertSame(2, $result['exitCode'], $target);
        $this->assertSame('', $result['stdout']);
        $this->assertStringContainsString('The target is not valid: give the origin of an application that listens on the loopback interface of this host, as http://127.0.0.1:<port>, with a port from 1024 to 65535 and without a path. No other address can be scanned.', $result['stderr']);
        $this->assertFileDoesNotExist($this->directory . '/log/arguments');
    }

    /** @return iterable<string, array{string}> */
    public static function otherTargets(): iterable
    {
        yield 'public site' => ['http://example.com'];
        yield 'public site with a port' => ['http://example.com:8080'];
        yield 'address of another machine' => ['http://192.168.0.10:8080'];
        yield 'every interface' => ['http://0.0.0.0:8080'];
        yield 'a name' => ['http://localhost:8080'];
        yield 'a name that starts like the address' => ['http://127.0.0.1.example.com:8080'];
        yield 'target as the user of another host' => ['http://127.0.0.1:8080@example.com'];
        yield 'TLS' => ['https://127.0.0.1:8443'];
        yield 'default port' => ['http://127.0.0.1:80'];
        yield 'no port' => ['http://127.0.0.1'];
        yield 'path' => ['http://127.0.0.1:8080/admin'];
    }

    #[Test]
    public function refusesATargetWithoutAnAdmittedAuthorizationThatListsIt(): void
    {
        $notAdmitted = 'The authorization was not admitted: the file must exist, hold at most 64 KiB, match its SHA-256 and be the canonical JSON of its schema, such as {"authorized_targets":["http://127.0.0.1:8080"],"schema_version":"1.0"}.';
        $digest = hash('sha256', self::AUTHORIZATION);
        $results = ['digest of another document' => $this->dast(['authorization-sha256' => str_repeat('0', 64)])];
        file_put_contents($this->authorization, self::AUTHORIZATION . "\n");
        $results['document changed after its digest was taken'] = $this->dast(['authorization-sha256' => $digest]);
        $results['document that is not canonical'] = $this->dast();
        file_put_contents($this->authorization, '{"authorized_targets":["*"],"schema_version":"1.0"}');
        $results['document that authorizes anything'] = $this->dast();
        file_put_contents($this->authorization, self::POLICY);
        $results['another owner document'] = $this->dast();
        unlink($this->authorization);
        $results['no document'] = $this->dast(['authorization-sha256' => $digest]);
        mkdir($this->authorization);
        $results['a directory'] = $this->dast(['authorization-sha256' => $digest]);
        foreach ($results as $case => $result) {
            $this->assertSame(2, $result['exitCode'], $case);
            $this->assertSame('', $result['stdout'], $case);
            $this->assertStringContainsString($notAdmitted, $result['stderr'], $case);
        }

        rmdir($this->authorization);
        file_put_contents($this->authorization, '{"authorized_targets":["http://127.0.0.1:8081","http://127.0.0.1:9090"],"schema_version":"1.0"}');
        $unlisted = $this->dast();
        $this->assertSame(2, $unlisted['exitCode']);
        $this->assertSame('', $unlisted['stdout']);
        $this->assertStringContainsString('The target is not authorized: the authorization document does not list it. Nothing was scanned.', $unlisted['stderr']);
        $this->assertFileDoesNotExist($this->directory . '/log/arguments');

        // The same document authorizes the targets it lists.
        $this->standIn(['@programName' => 'ZAP', '@version' => '2.17.1', 'site' => [['@name' => 'http://127.0.0.1:9090', 'alerts' => []]]], 0);
        $listed = $this->dast(['target' => 'http://127.0.0.1:9090']);
        $this->assertSame(0, $listed['exitCode'], $listed['stdout'] . $listed['stderr']);
        $this->assertStringStartsWith("Active scan of http://127.0.0.1:9090\n", $listed['stdout']);
    }

    #[Test]
    public function refusesAReleaseAnInstallationOrATemporaryDirectoryItCannotRunZapWith(): void
    {
        $old = $this->dast(['zap-version' => '2.16.1']);
        $this->assertSame(2, $old['exitCode']);
        $this->assertStringContainsString('Unsupported ZAP version: a stable 2.x release, 2.17.1 or newer, is required.', $old['stderr']);

        $other = $this->dast(['zap-version' => '2.18.0']);
        $this->assertSame(2, $other['exitCode']);
        $this->assertStringContainsString('The ZAP launcher must be the zap.sh of an extracted release of the declared version, in an installation only its owner can write', $other['stderr']);

        chmod($this->directory . '/zap/plugin', 0o777);
        $writable = $this->dast();
        $this->assertSame(2, $writable['exitCode']);
        $this->assertStringContainsString('in an installation only its owner can write: zap-<version>.jar, lib and plugin are expected beside it.', $writable['stderr']);
        chmod($this->directory . '/zap/plugin', 0o755);

        $java = $this->dast(['java-home' => $this->directory . '/missing-java']);
        $this->assertSame(2, $java['exitCode']);
        $this->assertStringContainsString('--java-home must be the canonical path of a directory that holds an executable bin/java.', $java['stderr']);

        mkdir($this->directory . '/temporary files', 0o700);
        $temporary = $this->dast([], ['TMPDIR' => $this->directory . '/temporary files']);
        $this->assertSame(2, $temporary['exitCode']);
        $this->assertStringContainsString('The temporary directory cannot be passed to Java: its path may hold letters, digits and the characters / . _ + - only.', $temporary['stderr']);
        $this->assertSame([], glob($this->directory . '/temporary files/*'));

        $absent = $this->dast([], ['TMPDIR' => $this->directory . '/missing']);
        $this->assertSame(2, $absent['exitCode']);
        $this->assertStringContainsString('The scan could not be started; verify the temporary directory.', $absent['stderr']);

        file_put_contents($this->policy, self::POLICY . "\n");
        $policy = $this->dast();
        $this->assertSame(2, $policy['exitCode']);
        $this->assertStringContainsString('The policy was not admitted', $policy['stderr']);

        foreach ([$old, $other, $writable, $java, $temporary, $absent, $policy] as $result) {
            $this->assertSame('', $result['stdout']);
        }
        $this->assertFileDoesNotExist($this->directory . '/log/arguments');
    }

    #[Test]
    public function refusesReportFilesItCannotWriteBeforeTheScan(): void
    {
        $directory = $this->dast(['json' => $this->directory . '/out']);
        $missing = $this->dast(['sarif' => $this->directory . '/missing/report.sarif']);
        $same = $this->dast(['json' => $this->directory . '/out/report', 'sarif' => $this->directory . '/out/report']);

        $this->assertSame([2, 2, 2], [$directory['exitCode'], $missing['exitCode'], $same['exitCode']]);
        $this->assertStringContainsString('--json must name a file in an existing directory, not a directory or a symbolic link.', $directory['stderr']);
        $this->assertStringContainsString('--sarif must name a file in an existing directory, not a directory or a symbolic link.', $missing['stderr']);
        $this->assertStringContainsString('--json and --sarif must name different files.', $same['stderr']);
        $this->assertFileDoesNotExist($this->directory . '/log/arguments');
    }

    #[Test]
    public function runsOnTheHostInsideAProjectOnly(): void
    {
        $outside = $this->kcode(['security:dast', ...$this->options()], \dirname($this->projectRoot));
        $this->assertSame(2, $outside['exitCode']);
        $this->assertStringContainsString('No Composer project found', $outside['stderr']);

        $container = $this->kcode(['--docker', 'security:dast', ...$this->options()]);
        $this->assertSame(2, $container['exitCode']);
        $this->assertStringContainsString('security:dast runs on the trusted host only; pass --no-docker.', $container['stderr']);
        $this->assertFileDoesNotExist($this->directory . '/log/arguments');
    }

    #[Test]
    public function isTheOnlyCommandThatStartsAnActiveScan(): void
    {
        $configuration = $this->directory . '/config.json';
        file_put_contents($configuration, json_encode([
            'schema_version' => '1.0', 'required' => ['zap-dast'], 'providers' => [[
                'id' => 'zap-dast', 'version' => '2.17.1', 'path' => $this->tool, 'sha256' => hash_file('sha256', $this->tool),
                'timeout_ms' => 30_000, 'output_bytes' => 1_048_576,
            ]],
        ], JSON_THROW_ON_ERROR));
        $result = $this->kcode([
            'security:scan', '--config=' . $configuration, '--config-sha256=' . hash_file('sha256', $configuration),
            '--policy=' . $this->policy, '--policy-sha256=' . hash('sha256', self::POLICY),
            '--revision=' . str_repeat('a', 40), '--source-sha256=' . str_repeat('b', 64), '--state=clean',
        ]);

        $this->assertSame(2, $result['exitCode']);
        $this->assertStringContainsString('The configuration names a provider this command does not run.', $result['stderr']);
        $this->assertFileDoesNotExist($this->directory . '/log/arguments');

        // No other part of the tool knows how to start ZAP: only this command names its adapter.
        $source = \dirname(__DIR__, 2) . '/src';
        $naming = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($source, \FilesystemIterator::SKIP_DOTS)) as $file) {
            /** @var \SplFileInfo $file */
            if ('php' === $file->getExtension() && str_contains((string) file_get_contents($file->getPathname()), 'ZapDastAdapter')) {
                $naming[] = substr($file->getPathname(), \strlen($source) + 1);
            }
        }
        sort($naming, SORT_STRING);
        $this->assertSame(['Command/SecurityDastCommand.php', 'Security/ZapDastAdapter.php'], $naming);
    }

    #[Test]
    public function isListedWithItsDescription(): void
    {
        $catalog = json_decode($this->kcode(['--help', '--json'], \dirname($this->projectRoot))['stdout'], true, 64, JSON_THROW_ON_ERROR);
        $this->assertIsArray($catalog);
        $this->assertIsArray($catalog['commands']);

        $this->assertSame(
            'Attack one authorized application on the loopback interface with a pinned OWASP ZAP release (trusted Linux host)',
            array_column($catalog['commands'], 'description', 'name')['security:dast'] ?? null,
        );
    }

    /**
     * @param array<string, string|null> $overrides
     * @param array<string, string> $environment
     * @return array{exitCode: int, stdout: string, stderr: string}
     */
    private function dast(array $overrides = [], array $environment = []): array
    {
        return $this->kcode(['security:dast', ...$this->options($overrides)], null, $environment);
    }

    /**
     * @param array<string, string|null> $overrides A null value leaves the option out
     * @return list<string>
     */
    private function options(array $overrides = []): array
    {
        $options = array_filter(array_replace([
            'target' => self::ORIGIN,
            'authorization' => $this->authorization,
            'authorization-sha256' => is_file($this->authorization) ? (string) hash_file('sha256', $this->authorization) : str_repeat('0', 64),
            'zap' => $this->tool,
            'zap-version' => '2.17.1',
            'zap-sha256' => is_file($this->tool) ? (string) hash_file('sha256', $this->tool) : str_repeat('0', 64),
            'policy' => $this->policy,
            'policy-sha256' => is_file($this->policy) ? (string) hash_file('sha256', $this->policy) : str_repeat('0', 64),
            'revision' => str_repeat('a', 40),
            'state' => 'clean',
        ], $overrides), static fn(?string $value): bool => null !== $value);

        return array_map(static fn(string $name, string $value): string => "--{$name}={$value}", array_keys($options), array_values($options));
    }

    /**
     * A protected launcher that records its arguments, environment, working directory and plan, then answers
     * like ZAP: it writes the report beside the plan its -autorun argument names and prints the given texts.
     * @param array<string, mixed>|string|null $report Null writes no report
     * @param string $before Shell command to run before answering
     */
    private function standIn(array|string|null $report, int $exitCode, string $stderr = '', string $stdout = '', string $before = ':'): void
    {
        $log = $this->directory . '/log';
        $answer = $this->directory . '/answer.json';
        if (null !== $report) {
            file_put_contents($answer, \is_string($report) ? $report : json_encode($report, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
        }
        @unlink($this->tool);
        file_put_contents($this->tool, \sprintf(
            "#!/bin/sh\nprintf '%%s\\n' \"\$@\" > %s\n"
            . "printf '%%s|%%s|%%s|%%s|%%s|%%s|%%s|%%s|%%s\\n' \"\$PATH\" \"\$HOME\" \"\$TMPDIR\" \"\${JAVA_TOOL_OPTIONS-unset}\" \"\${JAVA_HOME-unset}\" \"\${KCODE_TEST_CANARY-unset}\" \"\${HTTP_PROXY-unset}\" \"\${ZAP_AUTH_HEADER_VALUE-unset}\" \"\$(pwd)\" > %s\n"
            . "ls -A > %s\nprevious=\nfor argument in \"\$@\"; do if [ \"\$previous\" = -autorun ]; then plan=\"\$argument\"; fi; previous=\"\$argument\"; done\n"
            . "cp \"\$plan\" %s\nls -A \"\$(dirname \"\$plan\")\" > %s\n%s\n%s\nprintf '%%s' %s\nprintf '%%s' %s >&2\nexit %d\n",
            escapeshellarg($log . '/arguments'),
            escapeshellarg($log . '/environment'),
            escapeshellarg($log . '/files'),
            escapeshellarg($log . '/plan.yaml'),
            escapeshellarg($log . '/workspace'),
            $before,
            null === $report ? ':' : 'cat ' . escapeshellarg($answer) . ' > "$(dirname "$plan")/report.json"',
            escapeshellarg($stdout),
            escapeshellarg($stderr),
            $exitCode,
        ));
        chmod($this->tool, 0o755);
    }

    /** @return list<string> Arguments the stand-in was started with */
    private function arguments(): array
    {
        return explode("\n", trim((string) file_get_contents($this->directory . '/log/arguments')));
    }

    /**
     * @param list<array<string, mixed>> $alerts
     * @return array<string, mixed>
     */
    private function report(array $alerts): array
    {
        return self::baseReport($alerts);
    }

    /**
     * @param list<array<string, mixed>> $alerts
     * @return array<string, mixed>
     */
    private static function baseReport(array $alerts): array
    {
        return [
            '@programName' => 'ZAP', '@version' => '2.17.1', '@generated' => 'Tue, 8 Dec 2026 17:16:14', 'created' => '2026-12-08T20:16:14.262063138Z',
            'insights' => [['level' => 'Info', 'reason' => 'Informational', 'site' => self::ORIGIN, 'key' => 'insight.endpoint.total', 'description' => 'canary insight', 'statistic' => '9']],
            'site' => [['@name' => self::ORIGIN, '@host' => '127.0.0.1', '@port' => '8080', '@ssl' => 'false', 'alerts' => $alerts]],
            'sequences' => [],
        ];
    }

    /**
     * @param list<array{0: string, 1: string, 2: string}> $requests Method, path with query, and input of each instance
     * @return array<string, mixed>
     */
    private function alert(string $reference, string $risk, string $confidence, string $weakness, array $requests): array
    {
        return self::baseAlert($reference, $risk, $confidence, $weakness, $requests);
    }

    /**
     * @param list<array{0: string, 1: string, 2: string}> $requests
     * @return array{instances: list<array<string, string>>, ...<string, mixed>}
     */
    private static function baseAlert(string $reference, string $risk, string $confidence, string $weakness, array $requests): array
    {
        $instances = [];
        foreach ($requests as $index => [$method, $path, $input]) {
            $instances[] = [
                'id' => (string) $index, 'uri' => self::ORIGIN . $path, 'nodeName' => self::ORIGIN . $path . ' (canary)', 'method' => $method, 'param' => $input,
                'attack' => '<scrIpt>alert(1);</scRipt>', 'evidence' => 'canary evidence', 'otherinfo' => 'canary information',
            ];
        }

        return [
            'pluginid' => explode('-', $reference)[0], 'alertRef' => $reference, 'alert' => 'canary title', 'name' => 'canary title',
            'riskcode' => $risk, 'confidence' => $confidence, 'riskdesc' => 'canary (canary)', 'desc' => '<p>canary description</p>',
            'instances' => $instances, 'count' => (string) \count($instances), 'systemic' => false, 'solution' => '<p>canary solution</p>',
            'otherinfo' => '<p>canary information</p>', 'reference' => '<p>https://owasp.org/canary</p>', 'cweid' => $weakness, 'wascid' => '8', 'sourceid' => '1',
        ];
    }

    /**
     * @return array{context: array<string, mixed>, decision: array{passed: bool, reasons: list<string>}, reports: list<array{provider: string, version: string, sha256: string, status: string, findings: list<array<string, mixed>>}>}
     */
    private function evidence(string $bytes): array
    {
        /** @var array{context: array<string, mixed>, decision: array{passed: bool, reasons: list<string>}, reports: list<array{provider: string, version: string, sha256: string, status: string, findings: list<array<string, mixed>>}>} $evidence */
        $evidence = json_decode($bytes, true, 32, JSON_THROW_ON_ERROR);

        return $evidence;
    }
}
