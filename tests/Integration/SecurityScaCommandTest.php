<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Integration;

use const JSON_THROW_ON_ERROR;

use KaririCode\Devkit\Command\SecurityScaCommand;
use KaririCode\Devkit\Tests\Integration\Support\KcodeTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/**
 * CLI contract of `security:sca` with a stand-in executable in place of Composer.
 * Real Composer releases are exercised by tests/security-composer-real.php.
 */
#[CoversClass(SecurityScaCommand::class)]
final class SecurityScaCommandTest extends KcodeTestCase
{
    private const string CLEAN = '{"advisories":[],"abandoned":[]}';
    private const string VULNERABLE = '{"advisories":{"erusev/parsedown":[{"advisoryId":"PKSA-x5pn-v2gj-rt1g","packageName":"erusev/parsedown","title":"title-canary","cve":"CVE-2019-10905","severity":"high"}]},"abandoned":{"fzaninotto/faker":null}}';

    private string $tool;
    private string $home;

    protected function setUp(): void
    {
        if ('Linux' !== PHP_OS_FAMILY) {
            $this->markTestSkipped('The pinned provider path supports Linux only.');
        }
        parent::setUp();
        $directory = \dirname($this->projectRoot) . '/sca';
        $this->home = $directory . '/home';
        mkdir($this->home, 0o700, true);
        $this->tool = $directory . '/composer';
        file_put_contents($this->projectRoot . '/composer.lock', '{"packages":[],"packages-dev":[]}');
        $this->standIn(self::CLEAN, 0);
    }

    #[Test]
    public function printsItsUsageWithoutAProjectOrATool(): void
    {
        $result = $this->kcode(['security:sca', '--help'], \dirname($this->projectRoot));

        $this->assertSame(0, $result['exitCode']);
        $this->assertStringContainsString('--composer-sha256', $result['stdout']);
        $this->assertStringContainsString('Exit codes: 0 audit complete, no finding', $result['stdout']);
    }

    #[Test]
    public function printsTheOutcomeByDefault(): void
    {
        $result = $this->kcode(['security:sca', ...$this->arguments()]);
        $this->assertSame(0, $result['exitCode']);
        $this->assertSame("Composer audit: passed\n", $result['stdout']);
    }

    #[Test]
    public function passesACleanAuditAndPrintsCanonicalEvidence(): void
    {
        $result = $this->sca();

        $this->assertSame(0, $result['exitCode'], $result['stderr']);
        $this->assertSame('', $result['stderr']);
        $evidence = $this->evidence($result['stdout']);
        $this->assertSame(['passed' => true, 'reasons' => []], $evidence['decision']);
        $this->assertSame('complete', $evidence['reports'][0]['status']);
        $this->assertSame('composer-audit', $evidence['reports'][0]['provider']);
        $this->assertSame(str_repeat('a', 40), $evidence['context']['revision']);
        $this->assertFalse($evidence['context']['dirty']);
        $this->assertTrue($this->evidence($this->sca(['state' => 'dirty'])['stdout'])['context']['dirty']);
    }

    #[Test]
    public function givesTheToolAnExplicitEnvironmentOnly(): void
    {
        $this->sca([], ['KCODE_TEST_CANARY' => 'inherited-canary', 'COMPOSER_AUTH' => 'inherited-canary']);

        $this->assertSame(
            \sprintf("%s|%s|1.0.0|unset|unset\n", \dirname((string) realpath(PHP_BINARY)), $this->home),
            file_get_contents($this->home . '/environment'),
        );
    }

    #[Test]
    public function reportsAdvisoriesAndAbandonedPackagesAsBlockingFindings(): void
    {
        $this->standIn(self::VULNERABLE, 1);
        $result = $this->sca();

        $this->assertSame(1, $result['exitCode'], $result['stderr']);
        $this->assertSame('', $result['stderr']);
        $evidence = $this->evidence($result['stdout']);
        $this->assertFalse($evidence['decision']['passed']);
        $this->assertCount(2, $evidence['reports'][0]['findings']);
        $this->assertSame(['erusev/parsedown', 'fzaninotto/faker'], array_column($evidence['reports'][0]['findings'], 'subject'));
        $this->assertStringNotContainsString('canary', $result['stdout']);
    }

    #[Test]
    #[DataProvider('failingTools')]
    public function reportsAToolFailureAsIncompleteWithoutItsOutput(string $stdout, int $exitCode, string $stderr): void
    {
        $this->standIn($stdout, $exitCode, $stderr);
        $result = $this->sca();

        $this->assertSame(2, $result['exitCode']);
        $this->assertStringContainsString('Composer audit gave no admissible report', $result['stderr']);
        $this->assertStringNotContainsString('canary', $result['stdout'] . $result['stderr']);
        $evidence = $this->evidence($result['stdout']);
        $this->assertSame(['incomplete:composer-audit:error'], $evidence['decision']['reasons']);
        $this->assertSame([], $evidence['reports'][0]['findings']);
    }

    /** @return iterable<string, array{string, int, string}> */
    public static function failingTools(): iterable
    {
        yield 'network failure' => ['', 100, 'curl error 7 stderr-canary'];
        yield 'malformed lock' => ['', 1, '"./composer.lock" does not contain valid JSON stderr-canary'];
        yield 'report with a warning' => [self::CLEAN, 0, 'warning stderr-canary'];
        yield 'report cut short' => ['{"advisories":{"erusev/parsedown":[{"title":"title-canary"', 1, ''];
        yield 'findings with a success status' => [self::VULNERABLE, 0, ''];
        yield 'clean report with a failure status' => [self::CLEAN, 1, ''];
        yield 'suppressed advisory' => ['{"advisories":[],"ignored-advisories":{"erusev/parsedown":[{"title":"title-canary"}]},"abandoned":[]}', 0, ''];
    }

    #[Test]
    public function refusesAnExecutableThatIsMissingOrDoesNotMatchItsDigest(): void
    {
        $wrongDigest = $this->sca(['composer-sha256' => str_repeat('0', 64)]);
        $this->assertSame(2, $wrongDigest['exitCode']);
        $this->assertStringContainsString('The Composer executable was not admitted', $wrongDigest['stderr']);
        $this->assertSame(['incomplete:composer-audit:unavailable'], $this->evidence($wrongDigest['stdout'])['decision']['reasons']);
        $this->assertFileDoesNotExist($this->home . '/environment');

        $digest = (string) hash_file('sha256', $this->tool);
        unlink($this->tool);
        $missing = $this->sca(['composer-sha256' => $digest]);
        $this->assertSame(2, $missing['exitCode']);
        $this->assertStringContainsString('The Composer executable was not admitted', $missing['stderr']);
    }

    #[Test]
    #[DataProvider('invalidArguments')]
    public function rejectsArgumentsThatAreNotEveryOptionOnce(string $case): void
    {
        $arguments = $this->arguments();
        $arguments = match ($case) {
            'none' => [],
            'positional' => array_map(static fn(string $argument): string => substr($argument, (int) strpos($argument, '=') + 1), $arguments),
            'missing' => \array_slice($arguments, 1),
            'duplicate' => [...$arguments, $arguments[0]],
            'unknown' => [...$arguments, '--no-dev=1'],
            'flag' => [...\array_slice($arguments, 1), '--composer'],
            'relative path' => $this->arguments(['composer' => 'composer']),
            'path through a parent segment' => $this->arguments(['composer' => $this->home . '/../composer']),
            'path with an empty segment' => $this->arguments(['composer' => \dirname($this->tool) . '//composer']),
            'path with a control character' => $this->arguments(['composer' => $this->tool . "\x01"]),
            'uppercase digest' => $this->arguments(['composer-sha256' => str_repeat('A', 64)]),
            'short revision' => $this->arguments(['revision' => 'abc123']),
            'unknown state' => $this->arguments(['state' => 'unknown']),
        };
        $result = $this->kcode(['security:sca', ...$arguments]);

        $this->assertSame(2, $result['exitCode']);
        $this->assertStringContainsString('Invalid arguments; see kcode security:sca --help.', $result['stderr']);
        $this->assertSame('', $result['stdout']);
        $this->assertFileDoesNotExist($this->home . '/environment');
    }

    /** @return iterable<string, array{string}> */
    public static function invalidArguments(): iterable
    {
        foreach (['none', 'positional', 'missing', 'duplicate', 'unknown', 'flag', 'relative path', 'path through a parent segment', 'path with an empty segment', 'path with a control character', 'uppercase digest', 'short revision', 'unknown state'] as $case) {
            yield $case => [$case];
        }
    }

    #[Test]
    #[DataProvider('unsupportedVersions')]
    public function refusesAComposerVersionItCannotInterpret(string $version): void
    {
        $result = $this->sca(['composer-version' => $version]);

        $this->assertSame(2, $result['exitCode']);
        $this->assertStringContainsString('Unsupported Composer version', $result['stderr']);
        $this->assertSame(2, json_decode($result['stdout'], true, 32, JSON_THROW_ON_ERROR)['exit_code']);
    }

    /** @return iterable<string, array{string}> */
    public static function unsupportedVersions(): iterable
    {
        yield 'no --abandoned option' => ['2.7.9'];
        yield 'long-term 2.2' => ['2.2.33'];
        yield 'next major' => ['3.0.0'];
        yield 'two components' => ['2.11'];
    }

    #[Test]
    public function refusesAComposerHomeThatIsNotDedicated(): void
    {
        $missing = $this->sca(['composer-home' => $this->home . '/missing']);
        $this->assertSame(2, $missing['exitCode']);
        $this->assertStringContainsString('The Composer home must be an existing directory', $missing['stderr']);

        symlink($this->home, $this->home . '-link');
        $this->assertStringContainsString('canonical path', $this->sca(['composer-home' => $this->home . '-link'])['stderr']);

        foreach (['config.json', 'auth.json', 'composer.json'] as $name) {
            file_put_contents($this->home . '/' . $name, '{}');
            $result = $this->sca();
            $this->assertSame(2, $result['exitCode'], $name);
            $this->assertStringContainsString('must not contain config.json, auth.json or composer.json', $result['stderr']);
            unlink($this->home . '/' . $name);
        }
        $this->assertFileDoesNotExist($this->home . '/environment');
    }

    #[Test]
    public function namesTheWrongSettingOfTheProject(): void
    {
        file_put_contents($this->projectRoot . '/devkit.php', "<?php\n\nreturn ['tools' => ['infection/infection']];\n");
        $result = $this->sca();

        $this->assertSame(2, $result['exitCode']);
        $this->assertStringContainsString('Invalid devkit.php key "tools[0]": Expected string, got integer.', $result['stderr']);
        $this->assertStringNotContainsString('No Composer project found', $result['stderr']);
        $this->assertFileDoesNotExist($this->home . '/environment');
    }

    #[Test]
    public function namesTheManifestThatItCannotRead(): void
    {
        if (0 === posix_getuid()) {
            $this->markTestSkipped('The superuser reads every file.');
        }
        chmod($this->projectRoot . '/composer.json', 0o000);
        $result = $this->sca();

        $this->assertSame(
            [2, 2, "✗ Cannot read \"{$this->projectRoot}/composer.json\". Check filesystem permissions.\n"],
            [$result['exitCode'], json_decode($result['stdout'], true, 32, JSON_THROW_ON_ERROR)['exit_code'], $result['stderr']],
        );
        $this->assertFileDoesNotExist($this->home . '/environment');
    }

    #[Test]
    public function requiresAProjectWithAManifestAndALock(): void
    {
        unlink($this->projectRoot . '/composer.lock');
        $noLock = $this->sca();
        $this->assertSame(2, $noLock['exitCode']);
        $this->assertStringContainsString('a composer.lock are required', $noLock['stderr']);

        file_put_contents($this->projectRoot . '/composer.lock', '{}');
        file_put_contents($this->projectRoot . '/composer.json', '[]');
        $notAnObject = $this->sca();
        $this->assertSame(2, $notAnObject['exitCode']);
        $this->assertStringContainsString('composer.json is not a valid JSON object.', $notAnObject['stderr']);

        // Project detection, which every command shares, stops on a manifest that is not JSON.
        file_put_contents($this->projectRoot . '/composer.json', '{"name": "kariricode/demo",');
        $notJson = $this->sca();
        $this->assertSame(2, $notJson['exitCode']);
        $this->assertStringContainsString('No Composer project found: run inside a directory tree that has a valid composer.json.', $notJson['stderr']);
        $this->assertStringNotContainsString('Exception', $notJson['stderr']);

        $outside = $this->kcode(['security:sca', ...$this->arguments()], \dirname($this->projectRoot));
        $this->assertSame(2, $outside['exitCode']);
        $this->assertStringContainsString('No Composer project found', $outside['stderr']);
    }

    /** @param array<string, mixed> $manifest */
    #[Test]
    #[DataProvider('unsupportedManifests')]
    public function refusesAProjectWhoseConfigurationCanHideFindings(array $manifest, string $message): void
    {
        $this->writeComposerJson(['name' => 'kariricode/demo', ...$manifest]);
        $result = $this->sca();

        $this->assertSame(2, $result['exitCode']);
        $this->assertStringContainsString($message, $result['stderr']);
        $this->assertSame(2, json_decode($result['stdout'], true, 32, JSON_THROW_ON_ERROR)['exit_code']);
        $this->assertFileDoesNotExist($this->home . '/environment');
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function unsupportedManifests(): iterable
    {
        $policy = 'custom audit policies are not supported';
        $packagist = 'composer.json disables packagist.org';

        yield 'ignored advisories' => [['config' => ['audit' => ['ignore' => ['CVE-2019-10905']]]], $policy];
        yield 'ignored abandoned packages' => [['config' => ['audit' => ['abandoned' => 'ignore']]], $policy];
        yield 'policies disabled' => [['config' => ['policy' => false]], $policy];
        yield 'config is not an object' => [['config' => 'none'], $policy];
        yield 'packagist.org disabled in a list' => [['repositories' => [['packagist.org' => false]]], $packagist];
        yield 'packagist.org disabled after another repository' => [['repositories' => [['type' => 'vcs', 'url' => 'https://example.org/a.git'], ['packagist.org' => false]]], $packagist];
        yield 'packagist.org disabled in a map' => [['repositories' => ['packagist.org' => false]], $packagist];
        yield 'legacy packagist name' => [['repositories' => [['packagist' => false]]], $packagist];
    }

    #[Test]
    public function acceptsAProjectWithOrdinaryConfigurationAndRepositories(): void
    {
        $this->writeComposerJson([
            'name' => 'kariricode/demo',
            'config' => ['sort-packages' => true],
            'repositories' => [['type' => 'vcs', 'url' => 'https://example.org/a.git'], ['packagist.org' => true]],
        ]);

        $this->assertSame(0, $this->sca()['exitCode']);
    }

    #[Test]
    public function auditsTheToolchainLockAsItsOwnProvider(): void
    {
        mkdir($this->projectRoot . '/.kcode');
        file_put_contents($this->projectRoot . '/.kcode/composer.json', '{"name":"kariricode/devkit-tools"}');
        file_put_contents($this->projectRoot . '/.kcode/composer.lock', '{"packages":[],"packages-dev":[]}');
        $this->standIn(self::VULNERABLE, 1);
        $result = $this->sca(['scope' => 'toolchain']);

        $this->assertSame(1, $result['exitCode'], $result['stderr']);
        $evidence = $this->evidence($result['stdout']);
        $this->assertSame('composer-audit-toolchain', $evidence['reports'][0]['provider']);
        $this->assertSame(['composer-audit-toolchain'], array_unique(array_column($evidence['reports'][0]['findings'], 'provider')));
        $this->assertStringEndsWith('--no-ansi --working-dir=.kcode', (string) file_get_contents($this->home . '/arguments'));

        $project = $this->sca(['scope' => 'project']);
        $this->assertSame('composer-audit', $this->evidence($project['stdout'])['reports'][0]['provider']);
        $this->assertStringEndsWith('--no-ansi', (string) file_get_contents($this->home . '/arguments'));
    }

    #[Test]
    public function doesNotPassAToolchainAuditWithoutTheToolchainLock(): void
    {
        $missing = $this->sca(['scope' => 'toolchain']);
        $this->assertSame(2, $missing['exitCode']);
        $this->assertStringContainsString('The toolchain lock is missing', $missing['stderr']);
        $this->assertSame(2, json_decode($missing['stdout'], true, 32, JSON_THROW_ON_ERROR)['exit_code']);

        mkdir($this->projectRoot . '/.kcode');
        file_put_contents($this->projectRoot . '/.kcode/composer.json', '{"config":{"audit":{"ignore":["PKSA-x5pn-v2gj-rt1g"]}}}');
        file_put_contents($this->projectRoot . '/.kcode/composer.lock', '{}');
        $hidden = $this->sca(['scope' => 'toolchain']);
        $this->assertSame(2, $hidden['exitCode']);
        $this->assertStringContainsString('custom audit policies are not supported', $hidden['stderr']);
        $this->assertFileDoesNotExist($this->home . '/environment');
        $this->assertSame(0, $this->sca()['exitCode'], 'The project scope does not depend on the toolchain manifest.');
    }

    #[Test]
    public function rejectsAnUnknownOrRepeatedScope(): void
    {
        foreach ([['--scope=tools'], ['--scope='], ['--scope=project', '--scope=toolchain']] as $scope) {
            $result = $this->kcode(['security:sca', ...$this->arguments(), ...$scope]);
            $this->assertSame(2, $result['exitCode']);
            $this->assertStringContainsString('Invalid arguments', $result['stderr']);
        }
    }

    #[Test]
    public function refusesToRunThroughTheContainer(): void
    {
        $result = $this->kcode(['--docker', 'security:sca', ...$this->arguments()]);

        $this->assertSame(2, $result['exitCode']);
        $this->assertStringContainsString('security:sca runs on the trusted host only', $result['stderr']);
        $this->assertFileDoesNotExist($this->home . '/environment');
    }

    #[Test]
    public function isListedWithItsDescription(): void
    {
        $catalog = json_decode($this->kcode(['--help', '--json'], \dirname($this->projectRoot))['stdout'], true, 64, JSON_THROW_ON_ERROR);
        $this->assertIsArray($catalog);
        $this->assertIsArray($catalog['commands']);

        $this->assertSame(
            'Audit the project or toolchain lock with a pinned Composer executable (trusted Linux host)',
            array_column($catalog['commands'], 'description', 'name')['security:sca'] ?? null,
        );
    }

    /**
     * @param array<string, string> $overrides
     * @param array<string, string> $environment
     * @return array{exitCode: int, stdout: string, stderr: string}
     */
    private function sca(array $overrides = [], array $environment = []): array
    {
        return $this->kcode(['security:sca', '--json', ...$this->arguments($overrides)], null, $environment);
    }

    /**
     * @param array<string, string> $overrides
     * @return list<string>
     */
    private function arguments(array $overrides = []): array
    {
        $options = array_replace([
            'composer' => $this->tool,
            'composer-version' => '2.11.3',
            'composer-sha256' => is_file($this->tool) ? (string) hash_file('sha256', $this->tool) : str_repeat('0', 64),
            'composer-home' => $this->home,
            'revision' => str_repeat('a', 40),
            'source-sha256' => str_repeat('b', 64),
            'state' => 'clean',
        ], $overrides);

        return array_map(static fn(string $name, string $value): string => "--{$name}={$value}", array_keys($options), array_values($options));
    }

    /** A protected executable that records the environment it was given, then answers like Composer. */
    private function standIn(string $stdout, int $exitCode, string $stderr = ''): void
    {
        file_put_contents($this->tool, \sprintf(
            "#!/bin/sh\nprintf '%%s|%%s|%%s|%%s|%%s\\n' \"\$PATH\" \"\$COMPOSER_HOME\" \"\$COMPOSER_ROOT_VERSION\" \"\${KCODE_TEST_CANARY-unset}\" \"\${COMPOSER_AUTH-unset}\" > \"\$COMPOSER_HOME/environment\"\nprintf '%%s' \"\$*\" > \"\$COMPOSER_HOME/arguments\"\nprintf '%%s' %s\nprintf '%%s' %s >&2\nexit %d\n",
            escapeshellarg($stdout),
            escapeshellarg($stderr),
            $exitCode,
        ));
        chmod($this->tool, 0o700);
    }

    /** @return array{context: array<string, mixed>, reports: list<array<string, mixed>>, decision: array{passed: bool, reasons: list<string>}} */
    private function evidence(string $stdout): array
    {
        /** @var array{context: array<string, mixed>, reports: list<array<string, mixed>>, decision: array{passed: bool, reasons: list<string>}} */
        return json_decode($stdout, true, 32, JSON_THROW_ON_ERROR);
    }
}
