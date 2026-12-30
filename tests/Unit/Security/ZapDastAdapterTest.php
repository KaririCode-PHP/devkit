<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Security;

use InvalidArgumentException;
use JsonException;
use KaririCode\Contract\Exception\Configuration;
use KaririCode\Contract\Exception\Runtime;
use KaririCode\Devkit\Exception\ZapIncompleteScanException;
use KaririCode\Devkit\Exception\ZapInvalidReportException;
use KaririCode\Devkit\Exception\ZapInvalidScannerConfigurationException;
use KaririCode\Devkit\Exception\ZapUnauditableApplicationException;
use KaririCode\Devkit\Security\BoundedResult;
use KaririCode\Devkit\Security\ExecutionOutcome;
use KaririCode\Devkit\Security\LoopbackTarget;
use KaririCode\Devkit\Security\ProviderScanReport;
use KaririCode\Devkit\Security\SecurityFinding;
use KaririCode\Devkit\Security\SecurityFindingRecord;
use KaririCode\Devkit\Security\ZapDastAdapter;
use KaririCode\Devkit\Security\ZapRuntime;
use KaririCode\Devkit\ValueObject\Sha256;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Report shapes are the ones real ZAP 2.17.1 wrote with the `traditional-json` template. */
#[CoversClass(ZapIncompleteScanException::class)]
#[CoversClass(ZapInvalidReportException::class)]
#[CoversClass(ZapInvalidScannerConfigurationException::class)]
#[CoversClass(ZapUnauditableApplicationException::class)]
#[CoversClass(ZapDastAdapter::class)]
#[CoversClass(ZapRuntime::class)]
final class ZapDastAdapterTest extends TestCase
{
    private const string ORIGIN = 'http://127.0.0.1:8080';

    private string $directory = '';
    private string $launcher = '';
    private string $workspace = '';

    #[Override]
    protected function setUp(): void
    {
        $directory = sys_get_temp_dir() . '/kcode-zap-adapter-' . bin2hex(random_bytes(6));
        mkdir($directory . '/zap/lib', 0o755, true);
        mkdir($directory . '/zap/plugin', 0o755);
        mkdir($directory . '/workspace', 0o700);
        mkdir($directory . '/java/bin', 0o755, true);
        $this->directory = (string) realpath($directory);
        $this->launcher = $this->directory . '/zap/zap.sh';
        $this->workspace = $this->directory . '/workspace';
        file_put_contents($this->launcher, "#!/bin/sh\nexit 0\n");
        chmod($this->launcher, 0o755);
        file_put_contents($this->directory . '/zap/zap-2.17.1.jar', 'program');
        file_put_contents($this->directory . '/java/bin/java', "#!/bin/sh\nexit 0\n");
        chmod($this->directory . '/java/bin/java', 0o755);
        // The modes are set whatever the umask of the test run is.
        foreach (['/zap', '/zap/lib', '/zap/plugin'] as $path) {
            chmod($this->directory . $path, 0o755);
        }
        chmod($this->directory . '/zap/zap-2.17.1.jar', 0o644);
    }

    #[Override]
    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->directory));
    }

    #[Test]
    public function supportsStableReleasesFromTheOneItWasValidatedWith(): void
    {
        foreach (['2.17.1', '2.17.2', '2.18.0', '2.100.10'] as $version) {
            $this->assertTrue(ZapDastAdapter::supports($version), $version);
        }
        foreach (['2.17.0', '2.16.1', '2.9.0', '1.4.1', '3.0.0', '2.17', '2.17.1.1', '2.17.1-SNAPSHOT', 'D-2026-12-01', 'v2.17.1', '', "2.17.1\n"] as $version) {
            $this->assertFalse(ZapDastAdapter::supports($version), $version);
        }
        $this->assertSame('zap-dast', $this->adapter()->id());
    }

    /** @param array{0: string, 1: int} $arguments */
    #[Test]
    #[DataProvider('unusableRuns')]
    public function cannotBeBuiltForAnotherReleaseOrWithoutAProxyPortOfItsOwn(array $arguments): void
    {
        $this->expectException(ZapInvalidScannerConfigurationException::class);
        $this->expectExceptionMessage('Unsupported ZAP version or proxy port.');
        new ZapDastAdapter($arguments[0], Sha256::from(str_repeat('a', 64)), $this->target(), new ZapRuntime($this->launcher, $this->workspace, $arguments[1]));
    }

    /** @return iterable<string, array{array{0: string, 1: int}}> */
    public static function unusableRuns(): iterable
    {
        yield 'release before the validated one' => [['2.16.1', 39_001]];
        yield 'port zero' => [['2.17.1', 0]];
        yield 'port over 65535' => [['2.17.1', 65_536]];
        yield 'the port of the target' => [['2.17.1', 8080]];
    }

    #[Test]
    public function reservesAFreeLoopbackPortThatIsNotTheTarget(): void
    {
        $port = ZapDastAdapter::proxyPort($this->target());

        $this->assertNotNull($port);
        $this->assertNotSame(8080, $port);
        $server = stream_socket_server('tcp://127.0.0.1:' . $port);
        $this->assertIsResource($server);
        fclose($server);
    }

    #[Test]
    public function runsThePlanOnceWithEveryListenerOnTheLoopback(): void
    {
        $this->assertNull($this->adapter()->refusal());
        $this->assertSame([
            '-cmd', '-silent', '-dir', $this->workspace . '/zap',
            '-host', '127.0.0.1', '-port', '39001', '-config', 'api.enabled=false',
            '-config', 'oast.callback.localaddr=127.0.0.1', '-config', 'oast.callback.remoteaddr=127.0.0.1',
            '-autorun', $this->workspace . '/plan.yaml',
        ], $this->adapter()->arguments());
    }

    #[Test]
    public function givesZapAPrivateHomeAndTemporaryDirectoryThatJavaAlsoUses(): void
    {
        $expected = [
            'PATH' => '/usr/bin:/bin', 'HOME' => $this->workspace . '/home', 'TMPDIR' => $this->workspace . '/tmp',
            'JAVA_TOOL_OPTIONS' => '-Duser.home=' . $this->workspace . '/home -Djava.io.tmpdir=' . $this->workspace . '/tmp -XX:-UsePerfData',
        ];
        $this->assertSame($expected, $this->adapter()->environment());

        $java = $this->directory . '/java';
        $this->assertNull($this->adapter($java)->refusal());
        $this->assertSame([...$expected, 'JAVA_HOME' => $java], $this->adapter($java)->environment());
    }

    #[Test]
    public function plansAScanOfTheExactOriginWithoutABrowserOrATimeLimitOfItsOwn(): void
    {
        $plan = json_decode($this->adapter()->plan(), true, 16, JSON_THROW_ON_ERROR);
        $this->assertIsArray($plan);

        $this->assertSame(['failOnError' => true, 'failOnWarning' => false, 'continueOnFailure' => false, 'progressToStdout' => false], $plan['env']['parameters']);
        $this->assertCount(1, $plan['env']['contexts']);
        $context = $plan['env']['contexts'][0];
        $this->assertSame(['name', 'urls', 'excludePaths'], array_keys($context));
        // ZAP takes the URL as a prefix: the final slash keeps port 80801 out of a scan of port 8080.
        $this->assertSame([self::ORIGIN . '/'], $context['urls']);
        $this->assertCount(1, $context['excludePaths']);
        $excluded = '~' . $context['excludePaths'][0] . '~';
        foreach ([self::ORIGIN, self::ORIGIN . '/', self::ORIGIN . '/item?id=1', self::ORIGIN . '/a/b.php'] as $own) {
            $this->assertSame(0, preg_match($excluded, $own), $own);
        }
        $others = [
            'http://127.0.0.1:80801/', 'http://127.0.0.1:80801', 'http://127.0.0.1:808/', 'http://127x0y0z1:8080/', 'http://127.0.0.1:8080.example.com/',
            'http://127.0.0.1:8080@example.com/', 'https://127.0.0.1:8080/', 'http://127.0.0.2:8080/', 'http://localhost:8080/', 'http://example.com/',
            'http://example.com/?next=http://127.0.0.1:8080/', 'http://127.0.0.1:8080?debug=1',
        ];
        foreach ($others as $other) {
            $this->assertSame(1, preg_match($excluded, $other), $other);
        }

        $this->assertSame(['spider', 'passiveScan-wait', 'activeScan', 'passiveScan-wait', 'report'], array_column($plan['jobs'], 'type'));
        $this->assertSame(['context' => 'kcode'], $plan['jobs'][0]['parameters']);
        $this->assertSame(['context' => 'kcode'], $plan['jobs'][2]['parameters']);
        $this->assertSame(['rules' => [['id' => 40_026, 'name' => 'DOM XSS', 'threshold' => 'Off']]], $plan['jobs'][2]['policyDefinition']);
        $this->assertSame(['template' => 'traditional-json', 'reportDir' => $this->workspace, 'reportFile' => 'report.json'], $plan['jobs'][4]['parameters']);
        // The limit of the run is the only one: a limit inside ZAP would end a slow scan as a complete one.
        $this->assertStringNotContainsStringIgnoringCase('duration', $this->adapter()->plan());
        // Written as one JSON line that is also YAML: no escaped slash, and empty parameters as a mapping.
        $this->assertStringNotContainsString('\/', $this->adapter()->plan());
        $this->assertStringContainsString('{"type":"passiveScan-wait","parameters":{}}', $this->adapter()->plan());
        $this->assertStringContainsString('"excludePaths":["^(?!http://127\\\\.0\\\\.0\\\\.1:8080(?:/.*)?$).*$"]', $this->adapter()->plan());
    }

    #[Test]
    public function refusesAnInstallationThatIsNotAProtectedReleaseOfTheDeclaredVersion(): void
    {
        $installation = $this->directory . '/zap';
        $refusal = 'The ZAP launcher must be the zap.sh of an extracted release of the declared version, in an installation only its owner can write: zap-<version>.jar, lib and plugin are expected beside it.';
        $refused = function (string $case) use ($refusal): void {
            $adapter = $this->adapter();
            $this->assertSame($refusal, $adapter->refusal(), $case);

            try {
                $adapter->arguments();
                $this->fail($case);
            } catch (InvalidArgumentException $exception) {
                $this->assertSame('The application cannot be scanned reliably.', $exception->getMessage());
            }
        };

        rename($installation . '/zap-2.17.1.jar', $installation . '/zap-2.17.2.jar');
        $refused('program file of another release');
        rename($installation . '/zap-2.17.2.jar', $installation . '/zap-2.17.1.jar');
        $this->assertNull($this->adapter()->refusal());

        foreach (['', '/lib', '/plugin', '/zap-2.17.1.jar'] as $path) {
            $mode = fileperms($installation . $path) & 0o777;
            foreach ([0o020, 0o002] as $writable) {
                chmod($installation . $path, $mode | $writable);
                $refused(\sprintf('%s writable by others (%o)', $path, $writable));
            }
            chmod($installation . $path, $mode);
            $this->assertNull($this->adapter()->refusal());
        }

        rename($installation . '/plugin', $installation . '/plugin-real');
        $refused('no plugin directory');
        symlink($installation . '/plugin-real', $installation . '/plugin');
        $refused('plugin directory behind a link');
        unlink($installation . '/plugin');
        rename($installation . '/plugin-real', $installation . '/plugin');

        unlink($installation . '/zap-2.17.1.jar');
        mkdir($installation . '/zap-2.17.1.jar');
        $refused('program file that is a directory');
        rmdir($installation . '/zap-2.17.1.jar');
        file_put_contents($installation . '/zap-2.17.1.jar', 'program');
        chmod($installation . '/zap-2.17.1.jar', 0o644);

        rename($this->launcher, $installation . '/zap');
        $this->launcher = $installation . '/zap';
        $refused('launcher under another name');
    }

    #[Test]
    public function refusesAJavaHomeWithoutAnExecutableJava(): void
    {
        $refusal = '--java-home must be the canonical path of a directory that holds an executable bin/java.';
        $java = $this->directory . '/java';

        $this->assertSame($refusal, $this->adapter($this->directory . '/missing')->refusal());
        $this->assertSame($refusal, $this->adapter($java . '/bin/..')->refusal());
        symlink($java, $this->directory . '/java-link');
        $this->assertSame($refusal, $this->adapter($this->directory . '/java-link')->refusal());
        chmod($java . '/bin/java', 0o644);
        $this->assertSame($refusal, $this->adapter($java)->refusal());
        unlink($java . '/bin/java');
        mkdir($java . '/bin/java');
        $this->assertSame($refusal, $this->adapter($java)->refusal());
    }

    #[Test]
    #[DataProvider('unsafeWorkspaces')]
    public function refusesATemporaryDirectoryJavaOptionsCannotCarry(string $name): void
    {
        $workspace = $this->directory . '/' . $name;
        $adapter = new ZapDastAdapter('2.17.1', Sha256::from(str_repeat('a', 64)), $this->target(), new ZapRuntime($this->launcher, $workspace, 39_001));

        $this->assertSame('The temporary directory cannot be passed to Java: its path may hold letters, digits and the characters / . _ + - only.', $adapter->refusal());
        $this->expectException(ZapUnauditableApplicationException::class);
        $adapter->arguments();
    }

    /** @return iterable<string, array{string}> */
    public static function unsafeWorkspaces(): iterable
    {
        yield 'space, which would split the option' => ['my files'];
        yield 'double quote' => ['a"b'];
        yield 'single quote' => ["a'b"];
        yield 'line break' => ["a\nb"];
        yield 'another option after a tab' => ["a\t-Dhttp.proxyHost=example.com"];
    }

    #[Test]
    public function namesTheInstallationThenTheJavaHomeThenTheTemporaryDirectory(): void
    {
        $adapter = new ZapDastAdapter('2.17.1', Sha256::from(str_repeat('a', 64)), $this->target(), new ZapRuntime($this->launcher, $this->directory . '/my files', 39_001, $this->directory . '/missing'));

        $this->assertSame('--java-home must be the canonical path of a directory that holds an executable bin/java.', $adapter->refusal());
        rename($this->directory . '/zap/zap-2.17.1.jar', $this->directory . '/zap/zap-2.17.2.jar');
        $this->assertSame(
            'The ZAP launcher must be the zap.sh of an extracted release of the declared version, in an installation only its owner can write: zap-<version>.jar, lib and plugin are expected beside it.',
            $adapter->refusal(),
        );
    }

    #[Test]
    public function reportsEachRequestOfAnAlertWithoutTheScannerText(): void
    {
        $findings = $this->adapter()->normalize($this->completed($this->report([
            $this->alert('40012', '3', '2', '79', [['GET', '/search?q=%3C%2Fp%3E%3CscrIpt%3Ealert%281%29%3B%3C%2FscRipt%3E%3Cp%3E', 'q']]),
            $this->alert('10038-1', '2', '3', '693', [['GET', '', ''], ['GET', '/', ''], ['GET', '/item?id=1', ''], ['GET', '/robots.txt', '']]),
            $this->alert('10010', '1', '2', '1004', [['POST', '/login', 'session']]),
            $this->alert('10104', '0', '2', '0', [['GET', '/go?to=item', 'Header User-Agent']]),
            $this->alert('10111', '0', '4', '-1', [['POST', '/login', 'user']]),
        ])));

        $records = array_map(SecurityFindingRecord::fields(...), $findings);
        $this->assertSame([
            ['GET:/', '10038-1', 'medium', 'high', 'CWE-693'],
            ['GET:/go@Header_User-Agent', '10104', 'info', 'medium', null],
            ['GET:/item', '10038-1', 'medium', 'high', 'CWE-693'],
            ['GET:/robots.txt', '10038-1', 'medium', 'high', 'CWE-693'],
            ['GET:/search@q', '40012', 'high', 'medium', 'CWE-79'],
            ['POST:/login@session', '10010', 'low', 'medium', 'CWE-1004'],
            ['POST:/login@user', '10111', 'info', 'high', null],
        ], $this->facts($records));
        foreach ($records as $record) {
            $this->assertSame(
                ['zap-dast', '2.17.1', str_repeat('a', 64), 'other', 'control', null, $record['rule'], null, null, null],
                [$record['provider'], $record['provider_version'], $record['provider_sha256'], $record['category'], $record['subject_kind'], $record['line'], $record['occurrence'], $record['cve'], $record['cvss_tenths'], $record['cvss_vector']],
            );
        }
        $exported = implode('', array_map(SecurityFindingRecord::canonicalJson(...), $findings));
        foreach (['canary', 'scrIpt', 'alert', 'owasp', '127.0.0.1', '%3C'] as $text) {
            $this->assertStringNotContainsString($text, $exported, $text);
        }
        $this->assertFalse($this->adapter()->strayed());
    }

    #[Test]
    public function reportsTheSameRequestOnceAndNamesItInTheSubjectAlphabet(): void
    {
        $findings = $this->adapter()->normalize($this->completed($this->report([
            $this->alert('40018', '3', '2', '89', [
                ['GET', '/item?id=1%27', 'id'], ['GET', '/item?id=2+AND+1%3D1', 'id'], ['GET', '/item', 'id'], ['GET', '/item#top', 'id'],
            ]),
            $this->alert('90022', '1', '2', '550', [['GET', '/a%20b/<c>/ü', ''], ['DELETE', '/files/r$1', 'X-Forwarded-For: "x"'], ['GET', '/~user/@me/+tag', '_csrf']]),
        ])));

        $subjects = array_map(static fn(SecurityFinding $finding): string => (string) SecurityFindingRecord::fields($finding)['subject'], $findings);
        sort($subjects, SORT_STRING);
        $this->assertSame(['DELETE:/files/r_1@X-Forwarded-For:__x_', 'GET:/a_20b/_c_/__', 'GET:/item@id', 'GET:/~user/@me/+tag@_csrf'], $subjects);
    }

    #[Test]
    public function passesAnApplicationZapRaisesNoAlertFor(): void
    {
        $this->assertSame([], $this->adapter()->normalize($this->completed($this->report([]))));
    }

    /** @param array<string, mixed>|list<mixed> $report */
    #[Group('fail-closed')]
    #[Test]
    #[DataProvider('inadmissibleReports')]
    public function refusesAReportItCannotTrust(array $report, string $message): void
    {
        $adapter = $this->adapter();

        try {
            $adapter->normalize($this->completed($report));
            $this->fail('The report was admitted.');
        } catch (InvalidArgumentException $exception) {
            $this->assertSame($message, $exception->getMessage());
            $this->assertFalse($adapter->strayed());
            $this->assertFalse($adapter->tooLarge());
        }
    }

    /** @return iterable<string, array{array<string, mixed>|list<mixed>, string}> */
    public static function inadmissibleReports(): iterable
    {
        $instance = ['uri' => self::ORIGIN . '/item?id=1', 'method' => 'GET', 'param' => 'id'];
        $alert = ['alertRef' => '40018', 'riskcode' => '3', 'confidence' => '2', 'cweid' => '89', 'instances' => [$instance]];
        $report = static fn(array $alerts): array => ['@programName' => 'ZAP', '@version' => '2.17.1', 'site' => [['@name' => self::ORIGIN, 'alerts' => $alerts]]];
        $unsupported = 'Unsupported ZAP report, or the launcher is not the declared release.';
        $site = 'Invalid ZAP site.';
        $invalid = 'Invalid ZAP alert.';
        $instanceRefused = 'Invalid ZAP alert instance.';

        yield 'a list' => [[['@programName' => 'ZAP']], $unsupported];
        yield 'another program' => [['@programName' => 'Other'] + $report([]), $unsupported];
        yield 'no program name' => [array_diff_key($report([]), ['@programName' => true]), $unsupported];
        yield 'another release than the declared one' => [['@version' => '2.17.2'] + $report([]), $unsupported];
        yield 'no version' => [array_diff_key($report([]), ['@version' => true]), $unsupported];
        yield 'no site list' => [['@programName' => 'ZAP', '@version' => '2.17.1'], $unsupported];
        yield 'another release that requested nothing' => [['@programName' => 'ZAP', '@version' => '2.17.2', 'site' => []], $unsupported];
        yield 'no site, which means that nothing was requested' => [['@programName' => 'ZAP', '@version' => '2.17.1', 'site' => []], 'ZAP reports no request to the target.'];
        yield 'sites by name' => [['@programName' => 'ZAP', '@version' => '2.17.1', 'site' => ['first' => ['@name' => self::ORIGIN, 'alerts' => []]]], $unsupported];
        yield 'site list given as text' => [['@programName' => 'ZAP', '@version' => '2.17.1', 'site' => self::ORIGIN], $unsupported];
        yield 'site that is no object' => [['@programName' => 'ZAP', '@version' => '2.17.1', 'site' => [self::ORIGIN]], $site];
        yield 'site without alerts' => [['@programName' => 'ZAP', '@version' => '2.17.1', 'site' => [['@name' => self::ORIGIN]]], $site];
        yield 'site without alerts that is not the target' => [['@programName' => 'ZAP', '@version' => '2.17.1', 'site' => [['@name' => 'http://example.com']]], $site];
        yield 'alerts by name' => [['@programName' => 'ZAP', '@version' => '2.17.1', 'site' => [['@name' => self::ORIGIN, 'alerts' => ['first' => $alert]]]], $site];
        yield 'invalid alert before a site that is not the target' => [['@programName' => 'ZAP', '@version' => '2.17.1', 'site' => [['@name' => self::ORIGIN, 'alerts' => ['40018']], ['@name' => 'http://example.com', 'alerts' => []]]], $invalid];
        yield 'alert that is no object' => [$report(['40018']), $invalid];
        foreach (['alertRef', 'riskcode', 'confidence', 'cweid', 'instances'] as $field) {
            yield 'alert without ' . $field => [$report([array_diff_key($alert, [$field => true])]), $invalid];
        }
        $values = [
            'alertRef' => ['', 'sql-injection', '40018 ', '40018-', '-1', '1234567890', 40_018, '40018-1-2'],
            'riskcode' => ['4', '-1', '', 'High', 3, '03', ' 3'],
            'confidence' => ['0', '5', '', 'Medium', 2, '02'],
            'cweid' => ['', 'CWE-89', '-2', '089', '1234567890', 89, '89 '],
            'instances' => [[], 'none', ['first' => $instance]],
        ];
        foreach ($values as $field => $unwritten) {
            foreach ($unwritten as $index => $value) {
                yield \sprintf('alert with %s that is not one ZAP writes (%d)', $field, $index + 1) => [$report([[...$alert, $field => $value]]), $invalid];
            }
        }
        yield 'alert with a weakness ZAP does not write and a request outside the target' => [$report([[...$alert, 'cweid' => 'CWE-89', 'instances' => [[...$instance, 'uri' => 'http://example.com/item']]]]), $invalid];
        yield 'instance that is an empty list' => [$report([[...$alert, 'instances' => [[]]]]), $instanceRefused];
        yield 'instance that is no object' => [$report([[...$alert, 'instances' => ['GET /item']]]), $instanceRefused];
        foreach (['uri', 'method', 'param'] as $field) {
            yield 'instance without ' . $field => [$report([[...$alert, 'instances' => [array_diff_key($instance, [$field => true])]]]), $instanceRefused];
            yield 'instance with ' . $field . ' that is no text' => [$report([[...$alert, 'instances' => [[...$instance, $field => 7]]]]), $instanceRefused];
        }
        foreach (['get', '', 'GET ', 'GET/1', 'ABCDEFGHIJKLMNOPQ'] as $index => $method) {
            yield \sprintf('instance with a method that is no method name (%d)', $index + 1) => [$report([[...$alert, 'instances' => [[...$instance, 'method' => $method]]]]), $instanceRefused];
        }
        yield 'request outside the target with a method that is no method name' => [$report([[...$alert, 'instances' => [['uri' => 'http://example.com/item', 'method' => 'get', 'param' => '']]]]), $instanceRefused];
        yield 'invalid instance before a request outside the target' => [$report([[...$alert, 'instances' => [[...$instance, 'param' => 7], [...$instance, 'uri' => 'http://example.com/item']]]]), $instanceRefused];
        yield 'invalid instance before a request too long to name' => [$report([[...$alert, 'instances' => [[...$instance, 'param' => 7], [...$instance, 'param' => str_repeat('p', 1024)]]]]), $instanceRefused];
    }

    #[Test]
    public function refusesARequestTooLongToNameAndSaysThatTheResultIsTooLarge(): void
    {
        $adapter = $this->adapter();
        // "GET:" and a path of 1,020 characters are the longest subject a finding holds.
        $longest = '/' . str_repeat('a', 1019);
        $findings = $adapter->normalize($this->completed($this->report([$this->alert('40018', '3', '2', '89', [['GET', $longest, '']])])));
        $this->assertSame('GET:' . $longest, SecurityFindingRecord::fields($findings[0])['subject']);
        $this->assertFalse($adapter->tooLarge());

        $requests = [
            'path' => ['GET', $longest . 'a', ''],
            'path and input' => ['GET', '/' . str_repeat('a', 1015), 'name'],
            'input' => ['POST', '/login', str_repeat('p', 1024)],
        ];
        foreach ($requests as $label => $request) {
            try {
                $adapter->normalize($this->completed($this->report([$this->alert('40018', '3', '2', '89', [$request])])));
                $this->fail('A request too long to name was admitted: ' . $label);
            } catch (InvalidArgumentException $exception) {
                $this->assertSame('ZAP reports a request too long to name.', $exception->getMessage(), $label);
                $this->assertTrue($adapter->tooLarge(), $label);
                $this->assertFalse($adapter->strayed(), $label);
            }
        }

        // A request too long to name is refused before the next request of the alert is read.
        try {
            $adapter->normalize($this->completed($this->report([$this->alert('40018', '3', '2', '89', [$requests['input'], ['get', '/login', '']])])));
            $this->fail('A request too long to name was admitted before an invalid one.');
        } catch (InvalidArgumentException $exception) {
            $this->assertSame('ZAP reports a request too long to name.', $exception->getMessage());
            $this->assertTrue($adapter->tooLarge());
        }
        // The next report of the same adapter starts without that mark.
        $this->assertSame([], $adapter->normalize($this->completed($this->report([]))));
        $this->assertFalse($adapter->tooLarge());
    }

    /** @param array<string, mixed> $report */
    #[Test]
    #[DataProvider('strayedReports')]
    public function refusesAReportThatNamesAnythingOutsideTheTargetAndSaysSo(array $report, string $message): void
    {
        $adapter = $this->adapter();

        try {
            $adapter->normalize($this->completed($report));
            $this->fail('The report was admitted.');
        } catch (InvalidArgumentException $exception) {
            $this->assertSame($message, $exception->getMessage());
            $this->assertTrue($adapter->strayed());
            $this->assertFalse($adapter->tooLarge());
        }
        // The next report of the same adapter starts without that mark.
        $this->assertSame([], $adapter->normalize($this->completed($this->report([]))));
        $this->assertFalse($adapter->strayed());
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function strayedReports(): iterable
    {
        $alert = static fn(string $url): array => ['alertRef' => '10038-1', 'riskcode' => '2', 'confidence' => '3', 'cweid' => '693', 'instances' => [['uri' => $url, 'method' => 'GET', 'param' => '']]];
        $report = static fn(array $sites): array => ['@programName' => 'ZAP', '@version' => '2.17.1', 'site' => $sites];
        $own = ['@name' => self::ORIGIN, 'alerts' => [$alert(self::ORIGIN . '/')]];
        $site = 'ZAP reports a site that is not the target.';
        $request = 'ZAP reports a request outside the target.';

        yield 'second site whose port starts like the target port' => [$report([$own, ['@name' => 'http://127.0.0.1:80801', 'alerts' => [$alert('http://127.0.0.1:80801/')]]]), $site];
        yield 'second site without an alert' => [$report([['@name' => 'http://127.0.0.1:9090', 'alerts' => []], $own]), $site];
        yield 'site on another machine' => [$report([['@name' => 'http://example.com', 'alerts' => []]]), $site];
        yield 'site on another machine with an alert ZAP does not write' => [$report([['@name' => 'http://example.com', 'alerts' => ['40018']]]), $site];
        yield 'site on another machine before an invalid site' => [$report([['@name' => 'http://example.com', 'alerts' => []], ['@name' => self::ORIGIN]]), $site];
        yield 'target over TLS' => [$report([['@name' => 'https://127.0.0.1:8080', 'alerts' => []]]), $site];
        yield 'site name with a final slash' => [$report([['@name' => self::ORIGIN . '/', 'alerts' => []]]), $site];
        yield 'site without a name' => [$report([['alerts' => []]]), $site];
        yield 'request on another machine under the target site' => [$report([['@name' => self::ORIGIN, 'alerts' => [$alert('http://example.com/item')]]]), $request];
        yield 'request on a port that starts like the target port' => [$report([['@name' => self::ORIGIN, 'alerts' => [$alert('http://127.0.0.1:80801/item')]]]), $request];
        yield 'request that only mentions the target' => [$report([['@name' => self::ORIGIN, 'alerts' => [$alert('http://example.com/?next=' . self::ORIGIN . '/')]]]), $request];
        yield 'request too long to name outside the target' => [$report([['@name' => self::ORIGIN, 'alerts' => [$alert('http://example.com/' . str_repeat('a', 1100))]]]), $request];
        yield 'request outside the target before an invalid alert' => [$report([['@name' => self::ORIGIN, 'alerts' => [$alert('http://example.com/item'), '40018']]]), $request];
    }

    #[Test]
    public function refusesARunThatDidNotCompleteItsPlanOrLeftNoReport(): void
    {
        $adapter = $this->adapter();
        $report = json_encode($this->report([]), JSON_THROW_ON_ERROR);
        file_put_contents($this->workspace . '/report.json', $report);

        // ZAP ends with 1 after an error and with 2 after a warning, and may have written a report before that.
        foreach ([1, 2, 3, 127, 137] as $exitCode) {
            try {
                $adapter->normalize(new BoundedResult(ExecutionOutcome::Completed, $exitCode, '', ''));
                $this->fail('Exit code ' . $exitCode);
            } catch (InvalidArgumentException $exception) {
                $this->assertSame('ZAP did not complete its plan.', $exception->getMessage());
            }
        }
        foreach ([ExecutionOutcome::Timeout, ExecutionOutcome::OutputLimit, ExecutionOutcome::SpawnError] as $outcome) {
            try {
                $adapter->normalize(new BoundedResult($outcome, null, '', ''));
                $this->fail($outcome->value);
            } catch (InvalidArgumentException $exception) {
                $this->assertSame('ZAP did not complete its plan.', $exception->getMessage());
            }
        }
        $unsupported = [ZapInvalidReportException::class, 'Unsupported ZAP report, or the launcher is not the declared release.'];
        // The cut report ends inside a string, which the JSON parser names a control character error.
        $written = [
            '' => [JsonException::class, 'Syntax error'], '[]' => $unsupported, '"text"' => $unsupported, 'null' => $unsupported,
            substr($report, 0, -10) => [JsonException::class, 'Control character error, possibly incorrectly encoded'],
            substr($report, 0, -1) => [JsonException::class, 'Syntax error'],
            str_repeat('[', 33) . str_repeat(']', 33) => [JsonException::class, 'Maximum stack depth exceeded'],
        ];
        foreach ($written as $bytes => $expected) {
            file_put_contents($this->workspace . '/report.json', $bytes);

            try {
                $adapter->normalize(new BoundedResult(ExecutionOutcome::Completed, 0, '', ''));
                $this->fail($bytes);
            } catch (InvalidArgumentException|JsonException $exception) {
                $this->assertSame($expected, [$exception::class, $exception->getMessage()]);
                $this->assertFalse($adapter->strayed());
                $this->assertFalse($adapter->tooLarge());
            }
        }
        // What the run printed is never the report: only the file ZAP was told to write is read.
        unlink($this->workspace . '/report.json');
        foreach ([false, true] as $directory) {
            if ($directory) {
                mkdir($this->workspace . '/report.json');
            }

            try {
                $adapter->normalize(new BoundedResult(ExecutionOutcome::Completed, 0, $report, $report));
                $this->fail('A report was read.');
            } catch (InvalidArgumentException $exception) {
                $this->assertSame('ZAP wrote no report, or one too large to read.', $exception->getMessage());
            }
        }
    }

    #[Test]
    public function refusesAReportOverTheSizeOrTheMemoryItReadsWith(): void
    {
        $adapter = $this->adapter();
        $file = $this->workspace . '/report.json';
        $report = json_encode($this->report([]), JSON_THROW_ON_ERROR);
        // Valid JSON of the largest size that is read: trailing white space is part of the document.
        file_put_contents($file, $report . str_repeat(' ', 8_388_608 - \strlen($report)));
        $this->assertSame([], $adapter->normalize(new BoundedResult(ExecutionOutcome::Completed, 0, '', '')));

        file_put_contents($file, ' ', FILE_APPEND);

        try {
            $adapter->normalize(new BoundedResult(ExecutionOutcome::Completed, 0, '', ''));
            $this->fail('A report over the size was read.');
        } catch (InvalidArgumentException $exception) {
            $this->assertSame('ZAP wrote no report, or one too large to read.', $exception->getMessage());
            $this->assertTrue($adapter->tooLarge());
        }

        file_put_contents($file, $report . str_repeat(' ', 4_194_304 - \strlen($report)));
        $limit = \ini_get('memory_limit');
        // Twelve mebibytes are free: less than the five times its size that reading a report of four may take.
        ini_set('memory_limit', (string) (memory_get_usage(true) + 12_582_912));

        try {
            $adapter->normalize(new BoundedResult(ExecutionOutcome::Completed, 0, '', ''));
            $this->fail('A report was read without the memory for it.');
        } catch (InvalidArgumentException $exception) {
            $this->assertSame('ZAP wrote no report, or one too large to read.', $exception->getMessage());
            $this->assertTrue($adapter->tooLarge());
        } finally {
            ini_set('memory_limit', $limit);
        }
        $this->assertSame([], $adapter->normalize(new BoundedResult(ExecutionOutcome::Completed, 0, '', '')));
        $this->assertFalse($adapter->tooLarge());
    }

    #[Test]
    public function refusesMoreAlertsThanOneReportHolds(): void
    {
        $instances = [];
        for ($number = 0; $number <= ProviderScanReport::MAX_FINDINGS; ++$number) {
            $instances[] = ['GET', '/page/' . $number, ''];
        }
        $adapter = $this->adapter();

        try {
            $adapter->normalize($this->completed($this->report([$this->alert('10038-1', '2', '3', '693', $instances)])));
            $this->fail('The report was admitted.');
        } catch (InvalidArgumentException $exception) {
            $this->assertSame('ZAP reported more alerts than one report holds.', $exception->getMessage());
            $this->assertFalse($adapter->strayed());
            $this->assertTrue($adapter->tooLarge());
        }
        array_pop($instances);
        $this->assertCount(ProviderScanReport::MAX_FINDINGS, $adapter->normalize($this->completed($this->report([$this->alert('10038-1', '2', '3', '693', $instances)]))));
        $this->assertFalse($adapter->tooLarge());
    }

    private function target(): LoopbackTarget
    {
        return LoopbackTarget::fromOrigin(self::ORIGIN) ?? throw new InvalidArgumentException('Invalid test origin.');
    }

    private function adapter(?string $javaHome = null): ZapDastAdapter
    {
        return new ZapDastAdapter('2.17.1', Sha256::from(str_repeat('a', 64)), $this->target(), new ZapRuntime($this->launcher, $this->workspace, 39_001, $javaHome));
    }

    /**
     * Writes the report where ZAP was told to, and gives the result of a run that completed its plan.
     * @param array<string, mixed>|list<mixed> $report
     */
    private function completed(array $report): BoundedResult
    {
        file_put_contents($this->workspace . '/report.json', json_encode($report, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));

        return new BoundedResult(ExecutionOutcome::Completed, 0, 'Automation plan succeeded!', '');
    }

    /**
     * @param list<array<string, mixed>> $alerts
     * @return array<string, mixed>
     */
    private function report(array $alerts): array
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
        $instances = [];
        foreach ($requests as $index => [$method, $path, $input]) {
            $instances[] = [
                'id' => (string) $index, 'uri' => self::ORIGIN . $path, 'nodeName' => self::ORIGIN . $path . ' (canary)', 'method' => $method, 'param' => $input,
                'attack' => '</p><scrIpt>alert(1);</scRipt><p>', 'evidence' => 'canary evidence', 'otherinfo' => 'canary information',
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
     * @param list<array<string, string|int|null>> $records
     * @return list<array{string, string, string, string, ?string}> Subject, rule, severity, confidence and weakness of each record, in the order of the subjects
     */
    private function facts(array $records): array
    {
        $facts = array_map(
            static fn(array $record): array => [(string) $record['subject'], (string) $record['rule'], (string) $record['severity'], (string) $record['confidence'], null === $record['cwe'] ? null : (string) $record['cwe']],
            $records,
        );
        sort($facts);

        return $facts;
    }

    #[Test]
    public function usesTheOfficialFailureFamiliesAndFixedCodes(): void
    {
        foreach ([
            [ZapInvalidScannerConfigurationException::class, Configuration::class, 9650],
            [ZapUnauditableApplicationException::class, Configuration::class, 9651],
            [ZapIncompleteScanException::class, Runtime::class, 9652],
            [ZapInvalidReportException::class, Runtime::class, 9653],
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
