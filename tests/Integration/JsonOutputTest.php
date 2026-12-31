<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Integration;

use const JSON_THROW_ON_ERROR;

use KaririCode\Devkit\Command\AnalyseCommand;
use KaririCode\Devkit\Command\Application;
use KaririCode\Devkit\Command\CsFixCommand;
use KaririCode\Devkit\Command\QualityCommand;
use KaririCode\Devkit\Command\RectorCommand;
use KaririCode\Devkit\Command\TestCommand;
use KaririCode\Devkit\Core\Devkit;
use KaririCode\Devkit\Tests\Integration\Support\KcodeTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;

/**
 * The machine-readable output of kcode: the command list of `--help --json` and the JSON report of the
 * quality commands. Standard output must hold one JSON document and nothing else, also while the
 * toolchain is installed; the tools are the stand-ins the fake Composer installs.
 */
#[CoversClass(Application::class)]
#[CoversClass(QualityCommand::class)]
#[CoversClass(AnalyseCommand::class)]
#[CoversClass(TestCommand::class)]
#[CoversClass(CsFixCommand::class)]
#[CoversClass(RectorCommand::class)]
final class JsonOutputTest extends KcodeTestCase
{
    #[Test]
    public function explicitJsonPreservesNativeDocumentsAndReportsIncompleteInput(): void
    {
        $plain = $this->kcode(['docs:lint']);
        $json = $this->kcode(['docs:lint', '--json']);
        $this->assertSame($plain['exitCode'], $json['exitCode']);
        $this->assertSame($this->decode($plain['stdout']), $this->decode($json['stdout']));
        foreach (['docs:lint', 'security:sca'] as $name) {
            $invalid = $this->kcode([$name, '--json', '--unknown']);
            $this->assertSame(2, $invalid['exitCode']);
            $this->assertSame(2, $this->decode($invalid['stdout'])['exit_code']);
            $this->assertNotSame('', $invalid['stderr']);
        }
    }

    #[Test]
    public function listsEveryCommandAsJsonWithoutAProject(): void
    {
        $result = $this->kcode(['--help', '--json'], \dirname($this->projectRoot));

        $this->assertSame(0, $result['exitCode'], $result['stderr']);
        $this->assertSame('', $result['stderr']);
        $catalog = $this->decode($result['stdout']);
        $this->assertSame('1.0', $catalog['schema_version']);
        $this->assertSame('kcode', $catalog['name']);
        $this->assertSame(Devkit::version(), $catalog['version']);
        $this->assertSame(['--help', '--version', '--docker', '--no-docker'], array_column($catalog['options'], 'name'));

        $commands = array_column($catalog['commands'], null, 'name');
        $this->assertSame(['name' => 'quality', 'description' => 'Full pipeline: cs:check → analyse → config:providers → test', 'toolchain' => true, 'container' => true, 'json' => true], $commands['quality']);
        foreach (['test', 'analyse', 'cs:fix', 'rector', 'config:providers', 'complexity', 'security', 'security:sca', 'secret:scan', 'docs:lint'] as $name) {
            $this->assertTrue($commands[$name]['json'], $name);
        }
        $this->assertFalse($commands['init']['json']);
        $this->assertFalse($commands['docs:lint']['toolchain']);
        $this->assertSame($catalog, $this->decode($this->kcode(['help', '--json'], \dirname($this->projectRoot))['stdout']));
    }

    #[Test]
    public function keepsStandardOutputForTheReportWhileTheToolchainIsInstalled(): void
    {
        $composer = \dirname($this->projectRoot) . '/bin/composer-with-output';
        file_put_contents($composer, \sprintf("#!/bin/sh\necho composer-stdout-canary\nexec %s \"\$@\"\n", escapeshellarg(\dirname($this->projectRoot) . '/bin/composer')));
        chmod($composer, 0o755);

        $result = $this->kcode(['quality', '--json'], null, ['COMPOSER_BINARY' => $composer]);

        $this->assertSame(0, $result['exitCode'], $result['stderr']);
        $report = $this->decode($result['stdout']);
        $this->assertStringContainsString('composer-stdout-canary', $result['stderr']);
        $this->assertStringContainsString('⚙ Installing the toolchain into .kcode/vendor/', $result['stderr']);
        $this->assertSame('quality', $report['command']);
        $this->assertTrue($report['passed']);
        $this->assertSame(0, $report['exit_code']);
        $this->assertSame(['cs-fixer', 'phpstan', 'psalm', 'phpunit', 'config-providers'], array_column($report['tools'], 'tool'));
        $this->assertSame(['passed', 'skipped'], array_values(array_unique(array_column($report['tools'], 'status'))));
        $this->assertStringContainsString('php-cs-fixer fix', $report['tools'][0]['output']);
    }

    #[Test]
    public function reportsAFailedAnalyserAndAMissingOne(): void
    {
        $this->assertSame(0, $this->kcode(['init'])['exitCode']);
        $this->stub('phpstan', "echo phpstan-failure-canary \"\$@\"\nexit 1");
        unlink($this->projectRoot . '/.kcode/vendor/bin/psalm');

        $result = $this->kcode(['analyse', '--json', '--memory-limit=1G']);

        $this->assertSame(1, $result['exitCode'], $result['stderr']);
        $report = $this->decode($result['stdout']);
        $this->assertFalse($report['passed']);
        $this->assertSame(1, $report['exit_code']);
        $this->assertSame([['phpstan', 'failed', 1], ['psalm', 'skipped', null]], array_map(
            static fn(array $tool): array => [$tool['tool'], $tool['status'], $tool['exit_code']],
            $report['tools'],
        ));
        $this->assertStringContainsString('phpstan-failure-canary', $report['tools'][0]['output']);
        $this->assertStringContainsString('--memory-limit=1G', $report['tools'][0]['output']);
        $this->assertStringNotContainsString('--json', $report['tools'][0]['output']);
    }

    #[Test]
    public function reportsTheMissingToolsOfTheQualityPipeline(): void
    {
        $this->assertSame(0, $this->kcode(['init'])['exitCode']);
        unlink($this->projectRoot . '/.kcode/vendor/bin/psalm');

        $report = $this->decode($this->kcode(['quality', '--json'])['stdout']);

        $this->assertSame(['cs-fixer', 'phpstan', 'phpunit', 'psalm', 'config-providers'], array_column($report['tools'], 'tool'));
        $this->assertSame('skipped', $report['tools'][3]['status']);
        $this->assertTrue($report['passed']);
    }

    #[Test]
    public function forwardsTheArgumentsOfTheSingleToolCommandsWithoutTheJsonFlag(): void
    {
        $test = $this->decode($this->kcode(['test', '--json', '--filter=testExample'])['stdout']);
        $this->assertSame('phpunit', $test['tools'][0]['tool']);
        $this->assertStringContainsString('--filter=testExample', $test['tools'][0]['output']);
        $this->assertStringNotContainsString('--json', $test['tools'][0]['output']);

        $style = $this->decode($this->kcode(['cs:fix', '--check', '--json'])['stdout']);
        $this->assertSame(['cs:fix', 'cs-fixer'], [$style['command'], $style['tools'][0]['tool']]);
        $this->assertStringContainsString('--dry-run', $style['tools'][0]['output']);

        $rector = $this->decode($this->kcode(['rector', '--json'])['stdout']);
        $this->assertSame(['rector', 'rector'], [$rector['command'], $rector['tools'][0]['tool']]);
        $this->assertStringContainsString('--dry-run', $rector['tools'][0]['output']);
    }

    #[Test]
    public function printsTheHumanReportWithoutTheFlag(): void
    {
        $result = $this->kcode(['analyse']);

        $this->assertSame(0, $result['exitCode'], $result['stderr']);
        $this->assertStringContainsString('KaririCode Devkit — Analyse', $result['stdout']);
        $this->assertStringContainsString('Installing the toolchain into .kcode/vendor/', $result['stdout']);
    }

    /** Replace the stand-in of a toolchain binary with a shell script body. */
    private function stub(string $tool, string $body): void
    {
        $path = $this->projectRoot . '/.kcode/vendor/bin/' . $tool;
        file_put_contents($path, "#!/bin/sh\n{$body}\n");
        chmod($path, 0o755);
    }

    /** @return array<string, mixed> */
    private function decode(string $json): array
    {
        $document = json_decode($json, true, 64, JSON_THROW_ON_ERROR);
        $this->assertIsArray($document);

        /** @var array<string, mixed> $document */
        return $document;
    }
}
