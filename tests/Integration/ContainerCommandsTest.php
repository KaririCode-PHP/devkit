<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Integration;

use KaririCode\Devkit\Command\AbstractContainerCommand;
use KaririCode\Devkit\Command\DownCommand;
use KaririCode\Devkit\Command\ExecCommand;
use KaririCode\Devkit\Command\LogsCommand;
use KaririCode\Devkit\Command\PsCommand;
use KaririCode\Devkit\Command\ShellCommand;
use KaririCode\Devkit\Command\UpCommand;
use KaririCode\Devkit\Tests\Integration\Support\KcodeTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/**
 * `kcode up | down | shell | exec | ps | logs` through the real CLI,
 * with a stand-in docker binary.
 */
#[CoversClass(AbstractContainerCommand::class)]
#[CoversClass(UpCommand::class)]
#[CoversClass(DownCommand::class)]
#[CoversClass(ShellCommand::class)]
#[CoversClass(ExecCommand::class)]
#[CoversClass(PsCommand::class)]
#[CoversClass(LogsCommand::class)]
final class ContainerCommandsTest extends KcodeTestCase
{
    private function composePrefix(): string
    {
        return "compose --file {$this->projectRoot}/.kcode/docker/compose.yaml --project-name kcode-kariricode-demo";
    }

    #[Test]
    public function upGeneratesTheRuntimeAndStartsIt(): void
    {
        $result = $this->kcode(['up']);

        $this->assertSame(0, $result['exitCode'], $result['stderr']);
        $this->assertFileExists($this->projectRoot . '/.kcode/docker/compose.yaml');
        $this->assertFileExists($this->projectRoot . '/.kcode/docker/Dockerfile');
        $this->assertFileExists($this->projectRoot . '/.kcode/docker/php.ini');
        $this->assertStringContainsString("{$this->composePrefix()} up --detach --wait\n", $this->dockerCalls());
        $this->assertStringContainsString('Container running: kcode-kariricode-demo', $result['stdout']);
    }

    #[Test]
    public function upWithBuildForcesARebuild(): void
    {
        $this->kcode(['up', '--build']);

        $this->assertStringContainsString('up --detach --wait --build', $this->dockerCalls());
    }

    #[Test]
    public function downIsANoOpBeforeTheRuntimeExists(): void
    {
        $result = $this->kcode(['down']);

        $this->assertSame(0, $result['exitCode']);
        $this->assertStringContainsString('Nothing to stop', $result['stdout']);
        $this->assertSame('', $this->dockerCalls());
    }

    #[Test]
    public function downDoesNotTakeARuntimeItCannotSeeForAbsent(): void
    {
        if (0 === posix_getuid()) {
            $this->markTestSkipped('The superuser searches every directory.');
        }
        $this->kcode(['up']);
        $started = $this->dockerCalls();
        chmod($this->projectRoot . '/.kcode/docker', 0o000);
        $result = $this->kcode(['down']);
        chmod($this->projectRoot . '/.kcode/docker', 0o700);

        $this->assertSame(
            [1, "✗ Cannot read \"{$this->projectRoot}/.kcode/docker/compose.yaml\". Check filesystem permissions.\n"],
            [$result['exitCode'], $result['stderr']],
        );
        $this->assertSame($started, $this->dockerCalls());
    }

    #[Test]
    public function downRemovesTheContainersAndOptionallyVolumes(): void
    {
        $this->kcode(['up']);
        $this->kcode(['down', '--volumes']);

        $this->assertStringContainsString("{$this->composePrefix()} down --remove-orphans --volumes", $this->dockerCalls());
    }

    #[Test]
    public function execRunsTheCommandInTheRunningContainer(): void
    {
        $this->markContainerRunning();

        $result = $this->kcode(['exec', '--', 'php', '-v']);

        $this->assertSame(0, $result['exitCode'], $result['stderr']);
        $this->assertStringContainsString(
            "{$this->composePrefix()} {$this->execOptions()} php -v",
            $this->dockerCalls(),
        );
        $this->assertStringNotContainsString(' up ', $this->dockerCalls());
    }

    #[Test]
    public function execStartsAStoppedContainerFirst(): void
    {
        $this->kcode(['exec', 'composer', 'update']);

        $calls = $this->dockerCalls();

        $this->assertStringContainsString('up --detach --wait', $calls);
        $this->assertLessThan(strpos($calls, 'exec -T'), strpos($calls, 'up --detach'));
        $this->assertStringContainsString('php composer update', $calls);
    }

    #[Test]
    public function execWithoutACommandPrintsUsage(): void
    {
        $result = $this->kcode(['exec']);

        $this->assertSame(1, $result['exitCode']);
        $this->assertStringContainsString('Usage: kcode exec <command>', $result['stderr']);
    }

    #[Test]
    public function shellOpensTheRequestedShell(): void
    {
        $this->markContainerRunning();

        $this->kcode(['shell']);
        $this->kcode(['shell', 'bash']);

        $this->assertStringContainsString("--workdir {$this->projectRoot} php sh\n", $this->dockerCalls());
        $this->assertStringContainsString("--workdir {$this->projectRoot} php bash\n", $this->dockerCalls());
    }

    #[Test]
    public function psAndLogsPassArgumentsToCompose(): void
    {
        $this->kcode(['ps']);
        $this->kcode(['logs', '--follow', 'redis']);

        $this->assertStringContainsString("{$this->composePrefix()} ps\n", $this->dockerCalls());
        $this->assertStringContainsString("{$this->composePrefix()} logs --follow redis\n", $this->dockerCalls());
    }

    #[Test]
    public function containerCommandsWorkFromASubdirectory(): void
    {
        $result = $this->kcode(['up'], $this->projectRoot . '/tests/Unit');

        $this->assertSame(0, $result['exitCode'], $result['stderr']);
        $this->assertStringContainsString($this->composePrefix(), $this->dockerCalls());
    }

    #[Test]
    #[DataProvider('commands')]
    public function printsTheUsageAndThePurposeOfACommandWithoutRunningIt(string $command, string $usage, string $purpose): void
    {
        $result = $this->kcode([$command, '--help']);

        $this->assertSame(0, $result['exitCode'], $result['stderr']);
        $this->assertSame("Usage: {$usage}\n\n{$purpose}\n", $result['stdout']);
        $this->assertSame('', $this->dockerCalls());
        $this->assertDirectoryDoesNotExist($this->projectRoot . '/.kcode');
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function commands(): iterable
    {
        yield 'up' => ['up', 'kcode up [--build]', 'Start the PHP container (--build to rebuild the image)'];
        yield 'down' => ['down', 'kcode down [--volumes]', 'Stop and remove the PHP container (--volumes to drop volumes)'];
        yield 'ps' => ['ps', 'kcode ps [docker compose ps options...]', 'Show the state of the project containers'];
        yield 'logs' => ['logs', 'kcode logs [--follow] [<service>]', 'Show container logs (--follow, or a service name)'];
        yield 'exec' => ['exec', 'kcode exec <command> [arguments...]', 'Run a command in the PHP container (e.g. kcode exec composer update)'];
        yield 'shell' => ['shell', 'kcode shell [<shell>]', 'Open a shell in the PHP container (default: sh)'];
    }

    #[Test]
    public function upReportsAContainerThatDoesNotStart(): void
    {
        $result = $this->kcode(['up'], null, $this->dockerThatCannotStart());

        $this->assertSame(4, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertStringContainsString('docker compose up failed (exit 4).', $result['stderr']);
        $this->assertStringNotContainsString('Container running', $result['stdout']);
    }

    #[Test]
    public function execAndShellRunNothingWhenTheContainerDoesNotStart(): void
    {
        $environment = $this->dockerThatCannotStart();

        $exec = $this->kcode(['exec', 'php', '-v'], null, $environment);
        $shell = $this->kcode(['shell'], null, $environment);

        $this->assertSame([4, 4], [$exec['exitCode'], $shell['exitCode']], $exec['stderr'] . $shell['stderr']);
        $this->assertSame(2, substr_count($this->dockerCalls(), "{$this->composePrefix()} up --detach --wait\n"));
        $this->assertStringNotContainsString(' exec ', $this->dockerCalls());
    }

    #[Test]
    public function execAndShellUseTheContainerOfADockerRun(): void
    {
        $this->markContainerRunning();

        $exec = $this->kcode(['--docker', 'exec', 'php', '-v']);
        $shell = $this->kcode(['--docker', 'shell', 'bash']);

        $this->assertSame([0, 0], [$exec['exitCode'], $shell['exitCode']], $exec['stderr'] . $shell['stderr']);
        $this->assertStringContainsString("{$this->composePrefix()} {$this->execOptions()} php -v\n", $this->dockerCalls());
        $this->assertStringContainsString("{$this->composePrefix()} {$this->execOptions()} bash\n", $this->dockerCalls());
        $this->assertStringNotContainsString(' up ', $this->dockerCalls());
    }

    #[Test]
    public function dockerFlagRunsToolCommandsInTheContainer(): void
    {
        mkdir($this->projectRoot . '/.kcode/vendor/bin', 0o777, true);
        file_put_contents($this->projectRoot . '/.kcode/vendor/bin/phpunit', "#!/bin/sh\nexit 0\n");
        chmod($this->projectRoot . '/.kcode/vendor/bin/phpunit', 0o755);

        $result = $this->kcode(['test', '--docker']);

        $calls = $this->dockerCalls();

        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertStringContainsString('up --detach --wait', $calls);
        $this->assertStringContainsString(
            "php {$this->projectRoot}/.kcode/vendor/bin/phpunit --configuration {$this->projectRoot}/.kcode/phpunit.xml.dist",
            $calls,
        );
    }

    /**
     * A stand-in for docker that logs like the default one, reports no running container and fails to start one.
     *
     * @return array<string, string> The environment of a run that uses it
     */
    private function dockerThatCannotStart(): array
    {
        $path = \dirname($this->projectRoot) . '/docker-that-cannot-start';
        file_put_contents($path, "#!/bin/sh\necho \"docker \$*\" >> \"\$KCODE_FAKE_DOCKER_LOG\"\ncase \" \$* \" in *\" up \"*) exit 4 ;; esac\nexit 0\n");
        chmod($path, 0o755);

        return ['KCODE_DOCKER_BINARY' => $path];
    }
}
