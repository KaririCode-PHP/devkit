<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Integration;

use const JSON_THROW_ON_ERROR;

use KaririCode\Devkit\Command\AbstractSecurityScanCommand;
use KaririCode\Devkit\Command\AdmittedImageScan;
use KaririCode\Devkit\Command\SecurityImageCommand;
use KaririCode\Devkit\Tests\Integration\Support\KcodeTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/**
 * CLI contract of `security:image` with a stand-in executable in place of Trivy.
 * Real Trivy releases are exercised by tests/security-image-real.php.
 */
#[CoversClass(AbstractSecurityScanCommand::class)]
#[CoversClass(AdmittedImageScan::class)]
#[CoversClass(SecurityImageCommand::class)]
final class SecurityImageCommandTest extends KcodeTestCase
{
    private const string DIGEST = '72c42ed48c3a2db31b7dafe17d275b634664a708d901ec9fd57b1529280f01fb';
    private const string IMAGE_ID = 'sha256:961769676411f082461f9ef46626dd7a2d1e2b2a38e6a44364bcbecf51e66dd4';
    private const string POLICY = '{"minimum_blocking_severity":"high","schema_version":"1.0"}';

    private string $directory;
    private string $tool;
    private string $cache;
    private string $policy;

    protected function setUp(): void
    {
        if ('Linux' !== PHP_OS_FAMILY) {
            $this->markTestSkipped('The pinned provider path supports Linux only.');
        }
        parent::setUp();
        $this->directory = \dirname($this->projectRoot) . '/image';
        $this->cache = $this->directory . '/cache';
        mkdir($this->cache, 0o700, true);
        mkdir($this->directory . '/log', 0o700);
        mkdir($this->directory . '/out', 0o700);
        $this->tool = $this->directory . '/trivy';
        $this->policy = $this->directory . '/policy.json';
        file_put_contents($this->policy, self::POLICY);
        $this->standIn($this->report([$this->inventory('os-pkgs', 'debian')], ['Family' => 'debian', 'Name' => '13.2']), 0);
    }

    #[Test]
    public function printsItsUsageWithoutAProjectOrATool(): void
    {
        $result = $this->kcode(['security:image', '--help'], \dirname($this->projectRoot));

        $this->assertSame(0, $result['exitCode']);
        $this->assertStringContainsString('--image=<repository>@sha256:<digest> | --archive=<file>', $result['stdout']);
        $this->assertStringContainsString('It needs no Docker, containerd or Podman', $result['stdout']);
        $this->assertStringContainsString('Exit codes: 0 scan complete and no finding blocks', $result['stdout']);
    }

    #[Test]
    public function passesAnImageWithoutFindingsAndBindsTheEvidenceToItsDigest(): void
    {
        $result = $this->image(['json' => $this->directory . '/out/evidence.json']);

        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertSame('', $result['stderr']);
        $this->assertStringStartsWith('Image alpine@sha256:' . self::DIGEST . "\n  Image ID: " . self::IMAGE_ID . "\n  Operating system: debian 13.2\n  Package inventories checked: debian (os-pkgs)\n", $result['stdout']);
        $this->assertStringContainsString('Security scan of revision ' . str_repeat('a', 40) . ' (clean)', $result['stdout']);
        $this->assertMatchesRegularExpression('/^  trivy-image +0\.77\.0 +complete +0 +0$/m', $result['stdout']);
        $this->assertStringContainsString('Result: passed.', $result['stdout']);

        $bytes = (string) file_get_contents($this->directory . '/out/evidence.json');
        $evidence = $this->evidence($bytes);
        $this->assertStringContainsString('Evidence SHA-256: ' . hash('sha256', $bytes), $result['stdout']);
        $this->assertSame(self::DIGEST, $evidence['context']['source_sha256']);
        $this->assertSame(str_repeat('a', 40), $evidence['context']['revision']);
        $this->assertFalse($evidence['context']['dirty']);
        $this->assertSame(['passed' => true, 'reasons' => []], $evidence['decision']);
        $this->assertSame(['trivy-image', '0.77.0', 'complete', []], [
            $evidence['reports'][0]['provider'], $evidence['reports'][0]['version'], $evidence['reports'][0]['status'], $evidence['reports'][0]['findings'],
        ]);
        $this->assertSame(hash_file('sha256', $this->tool), $evidence['reports'][0]['sha256']);
        $arguments = $this->arguments();
        $this->assertMatchesRegularExpression('~\A--output=/.+/kcode-image-[0-9a-f]{16}/report\.json\z~', $arguments[10] ?? '');
        $this->assertSame([
            'image', '--scanners=vuln', '--format=json', '--quiet', '--exit-code=3', '--timeout=6m0s', '--disable-telemetry',
            '--skip-version-check', '--list-all-pkgs=false', '--cache-dir=' . $this->cache, $arguments[10], '--image-src=remote', 'alpine@sha256:' . self::DIGEST,
        ], $arguments);
        // No container engine takes part: the Docker stand-in of the test project was never started.
        $this->assertSame('', $this->dockerCalls());
    }

    #[Test]
    public function scansAnArchiveAndBindsTheEvidenceToItsBytes(): void
    {
        $archive = $this->directory . '/image.tar';
        file_put_contents($archive, 'archive bytes');
        $report = $this->report([$this->inventory('lang-pkgs', 'composer-vendor')]);
        unset($report['Metadata']['RepoDigests']);
        $this->standIn($report, 0);
        $result = $this->image(['image' => null, 'archive' => $archive, 'state' => 'dirty', 'json' => $this->directory . '/out/evidence.json']);

        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertStringStartsWith('Image archive, SHA-256 ' . hash('sha256', 'archive bytes') . "\n  Image ID: " . self::IMAGE_ID . "\n  Operating system: not detected\n  Package inventories checked: composer-vendor (lang-pkgs)\n", $result['stdout']);
        $this->assertStringContainsString('(with uncommitted changes)', $result['stdout']);
        $evidence = $this->evidence((string) file_get_contents($this->directory . '/out/evidence.json'));
        $this->assertSame(hash('sha256', 'archive bytes'), $evidence['context']['source_sha256']);
        $this->assertTrue($evidence['context']['dirty']);
        $arguments = $this->arguments();
        $this->assertSame('--input=' . $archive, $arguments[\count($arguments) - 1]);
        $this->assertNotContains('--image-src=remote', $arguments);
    }

    #[Test]
    public function reportsVulnerabilitiesUnderTheOwnerPolicyWithoutTheScannerText(): void
    {
        $this->standIn($this->report([
            $this->inventory('os-pkgs', 'alpine', [
                $this->vulnerability('CVE-2019-14697', 'musl', '1.1.22-r2', 'CRITICAL'),
                $this->vulnerability('CVE-2020-28928', 'musl', '1.1.22-r2', 'MEDIUM'),
            ]),
            $this->inventory('lang-pkgs', 'composer-vendor', [$this->vulnerability('CVE-2018-19296', 'phpmailer/phpmailer', 'v5.2.17', 'HIGH')]),
        ], ['Family' => 'alpine', 'Name' => '3.22.1', 'EOSL' => false]), 3, 'log-canary');
        $result = $this->image(['json' => $this->directory . '/out/evidence.json', 'sarif' => $this->directory . '/out/report.sarif']);

        $this->assertSame(1, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertSame('', $result['stderr']);
        $this->assertStringContainsString('Findings: 3, of which 2 block', $result['stdout']);
        $this->assertStringContainsString('  BLOCK  trivy-image: CVE-2019-14697 in package alpine/musl@1.1.22-r2 (severity critical, CWE-787, CVE-2019-14697)', $result['stdout']);
        $this->assertStringContainsString('  BLOCK  trivy-image: CVE-2018-19296 in package composer-vendor/phpmailer/phpmailer@v5.2.17 (severity high, CWE-787, CVE-2018-19296)', $result['stdout']);
        $this->assertStringContainsString('  allow  trivy-image: CVE-2020-28928 in package alpine/musl@1.1.22-r2 (severity medium, CWE-787, CVE-2020-28928)', $result['stdout']);
        $this->assertStringContainsString('Result: failed. 2 finding(s) block.', $result['stdout']);

        $evidence = $this->evidence((string) file_get_contents($this->directory . '/out/evidence.json'));
        $this->assertFalse($evidence['decision']['passed']);
        $this->assertCount(3, $evidence['reports'][0]['findings']);
        $this->assertSame(['infrastructure'], array_values(array_unique(array_column($evidence['reports'][0]['findings'], 'category'))));
        $this->assertSame([98, 'CVSS:3.1/AV:N/AC:L/PR:N/UI:N/S:U/C:H/I:H/A:H'], [$evidence['reports'][0]['findings'][0]['cvss_tenths'], $evidence['reports'][0]['findings'][0]['cvss_vector']]);

        /** @var array{version: string, runs: list<array{tool: array{driver: array{name: string, version: string}}, results: list<array<string, mixed>>, properties: array<string, mixed>}>} $sarif */
        $sarif = json_decode((string) file_get_contents($this->directory . '/out/report.sarif'), true, 32, JSON_THROW_ON_ERROR);
        $this->assertSame('2.1.0', $sarif['version']);
        $this->assertSame(['trivy-image', '0.77.0'], [$sarif['runs'][0]['tool']['driver']['name'], $sarif['runs'][0]['tool']['driver']['version']]);
        $this->assertCount(3, $sarif['runs'][0]['results']);
        $this->assertSame(self::DIGEST, $sarif['runs'][0]['properties']['sourceSha256']);

        foreach ([$result['stdout'], (string) file_get_contents($this->directory . '/out/evidence.json'), (string) file_get_contents($this->directory . '/out/report.sarif')] as $output) {
            $this->assertStringNotContainsString('canary', $output);
        }

        file_put_contents($this->policy, '{"minimum_blocking_severity":"critical","schema_version":"1.0"}');
        $this->assertStringContainsString('Findings: 3, of which 1 block', $this->image()['stdout']);
    }

    #[Test]
    public function blocksAnImageOnAReleaseWithoutSecurityFixesWhateverThePolicy(): void
    {
        file_put_contents($this->policy, '{"minimum_blocking_severity":"critical","schema_version":"1.0"}');
        $this->standIn($this->report([$this->inventory('os-pkgs', 'alpine')], ['Family' => 'alpine', 'Name' => '3.10.2', 'EOSL' => true]), 0);
        $result = $this->image();

        $this->assertSame(1, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertStringContainsString('  Operating system: alpine 3.10.2, end of service life', $result['stdout']);
        $this->assertStringContainsString('  BLOCK  trivy-image: os-end-of-service-life in package os/alpine@3.10.2 (severity unknown)', $result['stdout']);
    }

    #[Test]
    public function givesTheToolAnExplicitEnvironmentAndAnEmptyPrivateDirectory(): void
    {
        file_put_contents($this->projectRoot . '/trivy.yaml', "severity: CRITICAL\n");
        file_put_contents($this->projectRoot . '/.trivyignore', "CVE-2019-14697\n");
        $this->image([], [
            'KCODE_TEST_CANARY' => 'inherited-canary', 'DOCKER_HOST' => 'unix:///inherited-canary', 'TRIVY_USERNAME' => 'inherited-canary',
            'TRIVY_DB_REPOSITORY' => 'inherited-canary', 'HTTPS_PROXY' => 'http://inherited-canary',
        ]);

        $environment = explode('|', trim((string) file_get_contents($this->directory . '/log/environment')));
        $this->assertCount(9, $environment);
        [$path, $home, $temporary, $canary, $docker, $user, $repository, $proxy, $workingDirectory] = $environment;
        $this->assertSame(['/usr/bin:/bin', 'unset', 'unset', 'unset', 'unset', 'unset'], [$path, $canary, $docker, $user, $repository, $proxy]);
        $workspace = \dirname($workingDirectory);
        $this->assertSame([$workspace . '/home', $workspace . '/tmp', $workspace . '/work'], [$home, $temporary, $workingDirectory]);
        $this->assertStringStartsNotWith($this->projectRoot, $workingDirectory);
        // Trivy reads trivy.yaml and .trivyignore from its working directory: an empty one, never the project.
        $this->assertSame('', (string) file_get_contents($this->directory . '/log/files'));
        // The report, which holds the advisory text, is written inside that private directory and removed with it.
        $this->assertContains('--output=' . $workspace . '/report.json', $this->arguments());
        $this->assertDirectoryDoesNotExist($workspace);
    }

    /** @param array<string, mixed>|string|null $report */
    #[Test]
    #[DataProvider('failingTools')]
    public function reportsAScanItCannotTrustAsIncompleteWithoutTheToolOutput(array|string|null $report, int $exitCode, string $stderr, string $stdout = ''): void
    {
        $this->standIn($report, $exitCode, $stderr, $stdout);
        $result = $this->image(['json' => $this->directory . '/out/evidence.json']);

        $this->assertSame(2, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertSame('', $result['stderr']);
        $this->assertStringStartsWith('Image alpine@sha256:' . self::DIGEST . "\n\n", $result['stdout']);
        $this->assertMatchesRegularExpression('/^  trivy-image +0\.77\.0 +error +- +-$/m', $result['stdout']);
        $this->assertStringContainsString('  trivy-image: Trivy gave no admissible report: check that the image exists and can be read without credentials', $result['stdout']);
        $this->assertStringContainsString('Result: incomplete. 1 required or selected control(s) did not complete; 0 finding(s) block.', $result['stdout']);
        $this->assertStringNotContainsString('Image ID', $result['stdout']);
        $bytes = (string) file_get_contents($this->directory . '/out/evidence.json');
        $this->assertStringNotContainsString('canary', $result['stdout'] . $bytes);
        $evidence = $this->evidence($bytes);
        $this->assertSame(['incomplete:trivy-image:error'], $evidence['decision']['reasons']);
        $this->assertSame([], $evidence['reports'][0]['findings']);
    }

    /** @return iterable<string, array{0: array<string, mixed>|string|null, 1: int, 2: string, 3?: string}> */
    public static function failingTools(): iterable
    {
        $inventory = ['Target' => 'target', 'Class' => 'os-pkgs', 'Type' => 'alpine'];
        $finding = ['VulnerabilityID' => 'CVE-2019-14697', 'PkgName' => 'musl', 'InstalledVersion' => '1.1.22-r2', 'Severity' => 'CRITICAL', 'Title' => 'title-canary'];
        $base = self::baseReport([$inventory], null);

        yield 'image not found' => [null, 1, 'FATAL unable to find the specified image stderr-canary MANIFEST_UNKNOWN'];
        yield 'registry requires credentials' => [null, 1, 'FATAL UNAUTHORIZED: authentication required stderr-canary'];
        yield 'file that is no image archive' => [null, 1, 'FATAL unable to open as a Docker image: unexpected EOF stderr-canary'];
        yield 'database download failed' => [null, 1, 'FATAL failed to download vulnerability DB stderr-canary'];
        yield 'report written before a failure' => [$base, 1, 'FATAL stderr-canary'];
        yield 'report cut short' => ['{"SchemaVersion":2,"Results":[{"Vulnerabilities":[{"Title":"title-canary"', 3, ''];
        yield 'empty report file' => ['', 0, ''];
        yield 'report printed and not written' => [null, 0, '', json_encode($base, JSON_THROW_ON_ERROR)];
        yield 'image without a package inventory' => [array_diff_key($base, ['Results' => true]), 0, ''];
        yield 'report of another image' => [['Metadata' => ['ImageID' => self::IMAGE_ID, 'RepoDigests' => ['alpine@sha256:' . str_repeat('0', 64)]]] + $base, 0, ''];
        yield 'executable of another release' => [['Trivy' => ['Version' => '0.76.2']] + $base, 0, ''];
        yield 'vulnerabilities with a success status' => [self::baseReport([$inventory + ['Vulnerabilities' => [$finding]]], null), 0, ''];
        yield 'findings status without a vulnerability' => [$base, 3, ''];
        yield 'secret result' => [self::baseReport([['Target' => 'app/.env', 'Class' => 'secret', 'Secrets' => [['Match' => 'secret-canary']]]], null), 0, ''];
    }

    #[Test]
    public function reportsWhatIsTooLargeToListAsIncompleteAndNeverRunsOutOfMemory(): void
    {
        $report = json_encode($this->report([$this->inventory('os-pkgs', 'debian')], ['Family' => 'debian', 'Name' => '13.2']), JSON_THROW_ON_ERROR);
        mkdir($this->directory . '/ini', 0o700);
        file_put_contents($this->directory . '/ini/memory.ini', "memory_limit=32M\n");
        // Adds this directory to those PHP scans already; an empty entry stands for the default one.
        $limited = ['PHP_INI_SCAN_DIR' => getenv('PHP_INI_SCAN_DIR') . PATH_SEPARATOR . $this->directory . '/ini'];

        // Eight mebibytes of valid JSON: read as it is, and refused where five times that size is not free.
        $this->standIn($report . str_repeat(' ', 8_388_608 - \strlen($report)), 0);
        $read = $this->image();
        $this->assertSame(0, $read['exitCode'], $read['stdout'] . $read['stderr']);
        $this->assertStringContainsString('  Package inventories checked: debian (os-pkgs)', $read['stdout']);
        $results = ['memory limit' => $this->image(['json' => $this->directory . '/out/evidence.json'], $limited)];

        // One byte over the size that is read, without writing that much here.
        $handle = fopen($this->directory . '/answer.json', 'r+');
        $this->assertIsResource($handle);
        ftruncate($handle, 67_108_864 + 1);
        fclose($handle);
        $results['report size'] = $this->image();

        $vulnerabilities = [];
        for ($number = 0; $number <= 10_000; ++$number) {
            $vulnerabilities[] = ['VulnerabilityID' => \sprintf('CVE-2024-%05d', $number), 'PkgName' => 'linux-libc-dev', 'InstalledVersion' => '6.1.90-1', 'Severity' => 'LOW'];
        }
        $this->standIn($this->report([$this->inventory('os-pkgs', 'debian', $vulnerabilities)]), 3);
        $results['vulnerability count'] = $this->image();

        foreach ($results as $case => $result) {
            $this->assertSame(2, $result['exitCode'], $case . $result['stdout'] . $result['stderr']);
            $this->assertSame('', $result['stderr'], $case);
            $this->assertMatchesRegularExpression('/^  trivy-image +0\.77\.0 +error +- +-$/m', $result['stdout'], $case);
            $this->assertStringContainsString('  trivy-image: Trivy found more than can be listed: a report over 64 MiB or 10,000 vulnerabilities, or one that does not fit the PHP memory limit', $result['stdout'], $case);
            $this->assertStringNotContainsString('Trivy gave no admissible report', $result['stdout'], $case);
            $this->assertStringContainsString('Result: incomplete.', $result['stdout'], $case);
        }
        $this->assertSame(['incomplete:trivy-image:error'], $this->evidence((string) file_get_contents($this->directory . '/out/evidence.json'))['decision']['reasons']);
    }

    #[Test]
    public function reportsAnExecutableThatIsMissingOrDoesNotMatchItsDigest(): void
    {
        $wrongDigest = $this->image(['trivy-sha256' => str_repeat('0', 64), 'json' => $this->directory . '/out/evidence.json']);
        $this->assertSame(2, $wrongDigest['exitCode']);
        $this->assertMatchesRegularExpression('/^  trivy-image +0\.77\.0 +unavailable +- +-$/m', $wrongDigest['stdout']);
        $this->assertStringContainsString('  trivy-image: the Trivy executable was not admitted: it is missing, not a canonical protected path, or its SHA-256 differs from --trivy-sha256.', $wrongDigest['stdout']);
        $this->assertSame(['incomplete:trivy-image:unavailable'], $this->evidence((string) file_get_contents($this->directory . '/out/evidence.json'))['decision']['reasons']);
        $this->assertFileDoesNotExist($this->directory . '/log/arguments');

        $digest = (string) hash_file('sha256', $this->tool);
        unlink($this->tool);
        $missing = $this->image(['trivy-sha256' => $digest]);
        $this->assertSame(2, $missing['exitCode']);
        $this->assertStringContainsString('the Trivy executable was not admitted', $missing['stdout']);
        $this->assertStringContainsString('Result: incomplete.', $missing['stdout']);
    }

    #[Test]
    #[DataProvider('invalidArguments')]
    public function rejectsArgumentsThatAreNotEveryOptionOnceAndOneImage(string $case): void
    {
        $options = $this->options();
        $arguments = match ($case) {
            'none' => [],
            'positional' => ['alpine@sha256:' . self::DIGEST],
            'missing' => \array_slice($options, 1),
            'duplicate' => [...$options, $options[0]],
            'unknown' => [...$options, '--severity=CRITICAL'],
            'flag' => [...$options, '--ignore-unfixed'],
            'no image' => $this->options(['image' => null]),
            'image and archive' => [...$options, '--archive=' . $this->tool],
            'two images' => [...$options, '--image=php@sha256:' . self::DIGEST],
            'relative executable' => $this->options(['trivy' => 'trivy']),
            'executable through a parent segment' => $this->options(['trivy' => $this->directory . '/log/../trivy']),
            'executable through a current segment' => $this->options(['trivy' => $this->directory . '/./trivy']),
            'executable with an empty segment' => $this->options(['trivy' => $this->directory . '//trivy']),
            'uppercase digest' => $this->options(['trivy-sha256' => str_repeat('A', 64)]),
            'short revision' => $this->options(['revision' => 'abc123']),
            'unknown state' => $this->options(['state' => 'unknown']),
            'relative cache' => $this->options(['trivy-cache' => 'cache']),
            'empty image' => $this->options(['image' => '']),
        };
        $result = $this->kcode(['security:image', ...$arguments]);

        $this->assertSame(2, $result['exitCode']);
        $this->assertStringContainsString('Invalid arguments; see kcode security:image --help.', $result['stderr']);
        $this->assertSame('', $result['stdout']);
        $this->assertFileDoesNotExist($this->directory . '/log/arguments');
    }

    /** @return iterable<string, array{string}> */
    public static function invalidArguments(): iterable
    {
        foreach (['none', 'positional', 'missing', 'duplicate', 'unknown', 'flag', 'no image', 'image and archive', 'two images', 'relative executable', 'executable through a parent segment', 'executable through a current segment', 'executable with an empty segment', 'uppercase digest', 'short revision', 'unknown state', 'relative cache', 'empty image'] as $case) {
            yield $case => [$case];
        }
    }

    #[Test]
    #[DataProvider('invalidReferences')]
    public function refusesAnImageReferenceThatIsNotPinnedByDigest(string $reference): void
    {
        $result = $this->image(['image' => $reference]);

        $this->assertSame(2, $result['exitCode']);
        $this->assertStringContainsString('The image reference is not valid: select the image by digest, as <repository>@sha256:<64 hexadecimal characters>. A tag is not accepted, because it can name another image later.', $result['stderr']);
        $this->assertSame('', $result['stdout']);
        $this->assertFileDoesNotExist($this->directory . '/log/arguments');
    }

    /** @return iterable<string, array{string}> */
    public static function invalidReferences(): iterable
    {
        yield 'tag' => ['php:8.4-cli'];
        yield 'name only' => ['alpine'];
        yield 'latest' => ['alpine:latest'];
        yield 'tag and digest' => ['alpine:3.10.2@sha256:' . self::DIGEST];
        yield 'short digest' => ['alpine@sha256:abc123'];
        yield 'scheme' => ['https://docker.io/library/alpine@sha256:' . self::DIGEST];
        yield 'option of the scanner' => ['--input=/etc/passwd'];
        yield 'local daemon image' => ['docker-daemon:app@sha256:' . self::DIGEST];
        yield 'space' => ['alpine @sha256:' . self::DIGEST];
    }

    #[Test]
    public function refusesAnArchiveThatIsNotACanonicalRegularFile(): void
    {
        symlink($this->tool, $this->directory . '/link.tar');
        foreach ([$this->directory . '/missing.tar', $this->directory . '/out', $this->directory . '/link.tar', 'image.tar', $this->directory . '/out/../trivy'] as $archive) {
            $result = $this->image(['image' => null, 'archive' => $archive]);

            $this->assertSame(2, $result['exitCode'], $archive);
            $this->assertStringContainsString('The image archive must be an existing regular file given by its canonical path.', $result['stderr']);
            $this->assertSame('', $result['stdout']);
        }
        $this->assertFileDoesNotExist($this->directory . '/log/arguments');
    }

    #[Test]
    public function refusesATrivyReleaseItDoesNotSupport(): void
    {
        foreach (['0.69.4', '0.69.3', '0.71.0', '1.0.0', '0.77'] as $version) {
            $result = $this->image(['trivy-version' => $version]);

            $this->assertSame(2, $result['exitCode'], $version);
            $this->assertStringContainsString('Unsupported Trivy version: a stable 0.x release, 0.71.1 or newer, is required.', $result['stderr']);
            $this->assertSame('', $result['stdout']);
        }
        $this->assertFileDoesNotExist($this->directory . '/log/arguments');
    }

    #[Test]
    public function refusesACacheOtherUsersCanWriteAndAPolicyThatWasNotAdmitted(): void
    {
        $cache = 'The Trivy cache must be an existing directory given by its canonical path, writable by its owner only.';
        $this->assertStringContainsString($cache, $this->image(['trivy-cache' => $this->directory . '/missing'])['stderr']);
        chmod($this->cache, 0o777);
        $shared = $this->image();
        $this->assertSame([2, ''], [$shared['exitCode'], $shared['stdout']]);
        $this->assertStringContainsString($cache, $shared['stderr']);
        chmod($this->cache, 0o700);

        $policy = 'The policy was not admitted: the file must exist, hold at most 64 KiB, match its SHA-256 and follow its schema.';
        $this->assertStringContainsString($policy, $this->image(['policy-sha256' => str_repeat('0', 64)])['stderr']);
        $this->assertStringContainsString($policy, $this->image(['policy' => $this->directory . '/missing.json'])['stderr']);
        file_put_contents($this->policy, '{"schema_version":"1.0","minimum_blocking_severity":"high"}');
        $reordered = $this->image();
        $this->assertSame([2, ''], [$reordered['exitCode'], $reordered['stdout']]);
        $this->assertStringContainsString($policy, $reordered['stderr']);
        $this->assertFileDoesNotExist($this->directory . '/log/arguments');
    }

    #[Test]
    public function refusesReportFilesItCannotWriteBeforeTheScan(): void
    {
        $missing = $this->image(['json' => $this->directory . '/missing/evidence.json']);
        $this->assertSame(2, $missing['exitCode']);
        $this->assertStringContainsString('--json must name a file in an existing directory, not a directory or a symbolic link.', $missing['stderr']);

        $directory = $this->image(['sarif' => $this->directory . '/out']);
        $this->assertSame(2, $directory['exitCode']);
        $this->assertStringContainsString('--sarif must name a file in an existing directory, not a directory or a symbolic link.', $directory['stderr']);

        $same = $this->image(['json' => $this->directory . '/out/report', 'sarif' => $this->directory . '/out/report']);
        $this->assertSame(2, $same['exitCode']);
        $this->assertStringContainsString('--json and --sarif must name different files.', $same['stderr']);
        $this->assertFileDoesNotExist($this->directory . '/log/arguments');
    }

    #[Test]
    public function runsOnTheHostInsideAProjectOnly(): void
    {
        $outside = $this->kcode(['security:image', ...$this->options()], \dirname($this->projectRoot));
        $this->assertSame(2, $outside['exitCode']);
        $this->assertStringContainsString('No Composer project found', $outside['stderr']);

        $container = $this->kcode(['--docker', 'security:image', ...$this->options()]);
        $this->assertSame(2, $container['exitCode']);
        $this->assertStringContainsString('security:image runs on the trusted host only; pass --no-docker.', $container['stderr']);
        $this->assertFileDoesNotExist($this->directory . '/log/arguments');
    }

    #[Test]
    public function isTheOnlyCommandThatScansAnImage(): void
    {
        $configuration = $this->directory . '/config.json';
        file_put_contents($configuration, json_encode([
            'schema_version' => '1.0', 'required' => ['trivy-image'], 'providers' => [[
                'id' => 'trivy-image', 'version' => '0.77.0', 'path' => $this->tool, 'sha256' => hash_file('sha256', $this->tool),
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
    }

    #[Test]
    public function isListedWithItsDescription(): void
    {
        $catalog = json_decode($this->kcode(['--help', '--json'], \dirname($this->projectRoot))['stdout'], true, 64, JSON_THROW_ON_ERROR);
        $this->assertIsArray($catalog);
        $this->assertIsArray($catalog['commands']);

        $this->assertSame(
            'Scan one selected container image for known vulnerabilities with a pinned Trivy executable (trusted Linux host)',
            array_column($catalog['commands'], 'description', 'name')['security:image'] ?? null,
        );
    }

    #[Test]
    public function startsNoScanWithoutAPrivateDirectory(): void
    {
        $result = $this->image(['json' => $this->directory . '/out/evidence.json'], ['TMPDIR' => $this->directory . '/missing']);

        $this->assertSame(2, $result['exitCode']);
        $this->assertSame('', $result['stdout']);
        $this->assertStringContainsString('The image scan could not be started; verify the temporary directory.', $result['stderr']);
        $this->assertFileDoesNotExist($this->directory . '/log/arguments');
        $this->assertSame(['.', '..'], scandir($this->directory . '/out'));
    }

    /**
     * @param array<string, string|null> $overrides
     * @param array<string, string> $environment
     * @return array{exitCode: int, stdout: string, stderr: string}
     */
    private function image(array $overrides = [], array $environment = []): array
    {
        return $this->kcode(['security:image', ...$this->options($overrides)], null, $environment);
    }

    /**
     * @param array<string, string|null> $overrides A null value leaves the option out
     * @return list<string>
     */
    private function options(array $overrides = []): array
    {
        $options = array_filter(array_replace([
            'image' => 'alpine@sha256:' . self::DIGEST,
            'trivy' => $this->tool,
            'trivy-version' => '0.77.0',
            'trivy-sha256' => is_file($this->tool) ? (string) hash_file('sha256', $this->tool) : str_repeat('0', 64),
            'trivy-cache' => $this->cache,
            'policy' => $this->policy,
            'policy-sha256' => is_file($this->policy) ? (string) hash_file('sha256', $this->policy) : str_repeat('0', 64),
            'revision' => str_repeat('a', 40),
            'state' => 'clean',
        ], $overrides), static fn(?string $value): bool => null !== $value);

        return array_map(static fn(string $name, string $value): string => "--{$name}={$value}", array_keys($options), array_values($options));
    }

    /**
     * A protected executable that records its arguments, environment and working directory, then answers like
     * Trivy: it writes the report to the file its --output argument names and prints the given texts.
     * @param array<string, mixed>|string|null $report Null writes no report
     */
    private function standIn(array|string|null $report, int $exitCode, string $stderr = '', string $stdout = ''): void
    {
        $log = $this->directory . '/log';
        $answer = $this->directory . '/answer.json';
        if (null !== $report) {
            file_put_contents($answer, \is_string($report) ? $report : json_encode($report, JSON_THROW_ON_ERROR));
        }
        @unlink($this->tool);
        file_put_contents($this->tool, \sprintf(
            "#!/bin/sh\nprintf '%%s\\n' \"\$@\" > %s\n"
            . "printf '%%s|%%s|%%s|%%s|%%s|%%s|%%s|%%s|%%s\\n' \"\$PATH\" \"\$HOME\" \"\$TMPDIR\" \"\${KCODE_TEST_CANARY-unset}\" \"\${DOCKER_HOST-unset}\" \"\${TRIVY_USERNAME-unset}\" \"\${TRIVY_DB_REPOSITORY-unset}\" \"\${HTTPS_PROXY-unset}\" \"\$(pwd)\" > %s\n"
            . "ls -A > %s\nfor argument in \"\$@\"; do case \"\$argument\" in --output=*) output=\"\${argument#--output=}\" ;; esac; done\n"
            . "%s\nprintf '%%s' %s\nprintf '%%s' %s >&2\nexit %d\n",
            escapeshellarg($log . '/arguments'),
            escapeshellarg($log . '/environment'),
            escapeshellarg($log . '/files'),
            null === $report ? ':' : 'cat ' . escapeshellarg($answer) . ' > "$output"',
            escapeshellarg($stdout),
            escapeshellarg($stderr),
            $exitCode,
        ));
        chmod($this->tool, 0o700);
    }

    /** @return list<string> Arguments the stand-in was started with */
    private function arguments(): array
    {
        return explode("\n", trim((string) file_get_contents($this->directory . '/log/arguments')));
    }

    /**
     * @param list<array<string, mixed>> $results
     * @param array<string, mixed>|null $os
     * @return array<string, mixed>
     */
    private function report(array $results, ?array $os = null): array
    {
        return self::baseReport($results, $os);
    }

    /**
     * @param list<array<string, mixed>> $vulnerabilities
     * @return array<string, mixed>
     */
    private function inventory(string $class, string $type, array $vulnerabilities = []): array
    {
        $inventory = ['Target' => 'target of ' . $type, 'Class' => $class, 'Type' => $type];

        return [] === $vulnerabilities ? $inventory : $inventory + ['Vulnerabilities' => $vulnerabilities];
    }

    /** @return array<string, mixed> A vulnerability as Trivy reports it, with the text DevKit must not repeat */
    private function vulnerability(string $id, string $package, string $installed, string $severity): array
    {
        return [
            'VulnerabilityID' => $id, 'PkgName' => $package, 'InstalledVersion' => $installed, 'FixedVersion' => '9.9.9', 'Status' => 'fixed',
            'SeveritySource' => 'nvd', 'PrimaryURL' => 'https://example.org/url-canary', 'Title' => 'title-canary', 'Description' => 'description-canary',
            'Severity' => $severity, 'CweIDs' => ['CWE-787'],
            'CVSS' => ['nvd' => ['V3Vector' => 'CVSS:3.1/AV:N/AC:L/PR:N/UI:N/S:U/C:H/I:H/A:H', 'V3Score' => 9.8]],
            'References' => ['https://example.org/reference-canary'],
        ];
    }

    /**
     * @param list<array<string, mixed>> $results
     * @param array<string, mixed>|null $os
     * @return array<string, mixed>
     */
    private static function baseReport(array $results, ?array $os): array
    {
        $metadata = ['ImageID' => self::IMAGE_ID, 'RepoDigests' => ['alpine@sha256:' . self::DIGEST]];
        if (null !== $os) {
            $metadata['OS'] = $os;
        }

        return ['SchemaVersion' => 2, 'Trivy' => ['Version' => '0.77.0'], 'ArtifactName' => 'alpine@sha256:' . self::DIGEST, 'ArtifactType' => 'container_image', 'Metadata' => $metadata, 'Results' => $results];
    }

    /** @return array{context: array<string, mixed>, reports: list<array<string, mixed>>, decision: array{passed: bool, reasons: list<string>}} */
    private function evidence(string $bytes): array
    {
        /** @var array{context: array<string, mixed>, reports: list<array<string, mixed>>, decision: array{passed: bool, reasons: list<string>}} */
        return json_decode($bytes, true, 32, JSON_THROW_ON_ERROR);
    }
}
