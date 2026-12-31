<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Integration\Support;

use FilesystemIterator;

use const JSON_PRETTY_PRINT;
use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;

/**
 * Runs the real `bin/kcode` against a throw-away project.
 *
 * Docker and Composer are replaced by stand-in scripts (KCODE_DOCKER_BINARY,
 * COMPOSER_BINARY) that log their arguments, so the full CLI wiring is
 * exercised without network access or a container engine.
 */
abstract class KcodeTestCase extends TestCase
{
    protected string $projectRoot;
    protected string $dockerLog;
    protected string $composerLog;
    private string $sandbox;

    protected function setUp(): void
    {
        $this->sandbox = sys_get_temp_dir() . '/kcode_integration_' . bin2hex(random_bytes(8));
        $this->projectRoot = $this->sandbox . '/project';
        mkdir($this->projectRoot . '/src', 0o777, true);
        mkdir($this->projectRoot . '/tests/Unit', 0o777, true);
        mkdir($this->sandbox . '/bin', 0o777, true);
        mkdir($this->sandbox . '/tmp', 0o700);
        $this->sandbox = (string) realpath($this->sandbox);

        $this->projectRoot = (string) realpath($this->projectRoot);
        $this->dockerLog = $this->sandbox . '/docker.log';
        $this->composerLog = $this->sandbox . '/composer.log';

        $this->writeComposerJson([
            'name' => 'kariricode/demo',
            'require' => ['php' => '^8.4'],
            'autoload' => ['psr-4' => ['KaririCode\\Demo\\' => 'src/']],
            'autoload-dev' => ['psr-4' => ['KaririCode\\Demo\\Tests\\' => 'tests/']],
        ]);

        $this->writeFakeDocker();
        $this->writeFakeComposer();
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->sandbox);
    }

    /**
     * @param list<string>          $arguments
     * @param array<string, string> $environment
     * @param string                $input       What the launcher reads on standard input before it closes
     * @param bool                  $isRead      False closes the pipe of the output at once, as `head` does when it has enough
     * @param bool                  $isTerminal  True makes the output of the launcher a terminal
     * @return array{exitCode: int, stdout: string, stderr: string}
     */
    protected function kcode(array $arguments, ?string $workingDirectory = null, array $environment = [], string $input = '', bool $isRead = true, bool $isTerminal = false): array
    {
        $binary = \dirname(__DIR__, 3) . '/bin/kcode';
        $variables = array_replace(getenv(), [
            'KCODE_DOCKER_BINARY' => $this->sandbox . '/bin/docker',
            'COMPOSER_BINARY' => $this->sandbox . '/bin/composer',
            'KCODE_FAKE_DOCKER_LOG' => $this->dockerLog,
            'KCODE_FAKE_COMPOSER_LOG' => $this->composerLog,
            'KCODE_FAKE_RUNNING' => $this->sandbox . '/running',
            // Isolate from the caller's settings; tests opt in explicitly.
            'KCODE_NO_PROVISION' => '',
            'KCODE_UNTRUSTED' => '',
            'KCODE_DOCKER' => '',
            'XDEBUG_MODE' => '',
            'NO_COLOR' => '1',
            'TMPDIR' => $this->temporaryDirectory(),
        ], $environment);

        $coverage = ChildCoverage::start($this->temporaryDirectory());
        $mutation = MutationChild::current();
        if ($coverage instanceof ChildCoverage && $mutation instanceof MutationChild) {
            throw new RuntimeException('The test cannot prepend both coverage and mutation bootstraps.');
        }
        $process = proc_open(
            ['php', ...($mutation?->options() ?? $coverage?->options() ?? []), $binary, ...$arguments],
            [0 => ['pipe', 'r'], 1 => $isTerminal ? ['pty'] : ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            $workingDirectory ?? $this->projectRoot,
            [...$variables, ...$coverage?->environment() ?? []],
        );

        $this->assertIsResource($process);

        fwrite($pipes[0], $input);
        fclose($pipes[0]);
        // Linux ends the output of a terminal with a read error where a pipe has an end.
        $stdout = $isRead ? (string) ($isTerminal ? @stream_get_contents($pipes[1]) : stream_get_contents($pipes[1])) : '';
        fclose($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);
        $coverage?->finish($this);

        return ['exitCode' => $exitCode, 'stdout' => $stdout, 'stderr' => $stderr];
    }

    /** The private temporary directory of the child processes started by this test. */
    protected function temporaryDirectory(): string
    {
        return $this->sandbox . '/tmp';
    }

    /**
     * The environment of a run whose PHP cannot read the given paths: `open_basedir` lets it read the code of
     * the launcher (bin/, src/, vendor/ and tests/ of this repository) and this test's private sandbox only. Skips
     * only when a requested inaccessible path is itself inside an allowed directory.
     *
     * @return array<string, string>
     */
    protected function withUnreadable(string ...$paths): array
    {
        $root = \dirname(__DIR__, 3);
        $readable = [$root . '/bin', $root . '/src', $root . '/vendor', $root . '/tests', $this->sandbox];
        foreach ($paths as $path) {
            foreach ($readable as $directory) {
                if (str_starts_with($path . '/', $directory . '/')) {
                    $this->markTestSkipped(\sprintf('%s is in %s, which the launcher has to read.', $path, $directory));
                }
            }
        }
        // The mutation worker can read only its own instrumentation in addition
        // to the existing test paths. No path requested as unreadable is admitted.
        $instrumentation = MutationChild::current()?->readablePaths() ?? [];
        foreach ($paths as $path) {
            foreach ($instrumentation as $directory) {
                if (str_starts_with($path . '/', $directory . '/')) {
                    throw new RuntimeException('The denied test path overlaps mutation instrumentation.');
                }
            }
        }
        $readable = [...$readable, ...$instrumentation];

        return $this->withSettings(\sprintf("open_basedir = \"%s\"\ndisplay_errors = Off\nlog_errors = Off\n", implode(PATH_SEPARATOR, $readable)));
    }

    /**
     * The environment of a run whose PHP writes its warnings and notices to standard error, whatever the php.ini of this
     * host says.
     *
     * @return array<string, string>
     */
    protected function withNoticesOnStandardError(): array
    {
        return $this->withSettings("display_errors = stderr\nlog_errors = Off\n");
    }

    /**
     * The `docker compose exec` options kcode adds in this environment: commands
     * run as the invoking user, so non-root runners (CI) get `--user uid:gid`.
     */
    protected function execOptions(): string
    {
        $uid = \function_exists('posix_getuid') ? posix_getuid() : 0;
        $user = 0 === $uid ? '' : \sprintf('--user %d:%d ', $uid, posix_getgid());

        return "exec -T {$user}--workdir {$this->projectRoot} php";
    }

    /** Make the fake `docker compose ps` report the php service as running. */
    protected function markContainerRunning(): void
    {
        touch($this->sandbox . '/running');
    }

    protected function dockerCalls(): string
    {
        return is_file($this->dockerLog) ? (string) file_get_contents($this->dockerLog) : '';
    }

    protected function composerCalls(): string
    {
        return is_file($this->composerLog) ? (string) file_get_contents($this->composerLog) : '';
    }

    /** @param array<string, mixed> $manifest */
    protected function writeComposerJson(array $manifest): void
    {
        file_put_contents(
            $this->projectRoot . '/composer.json',
            json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n",
        );
    }

    /** Installs the reference project of tests/Fixtures/sbom: a project lock and, unless left out, a toolchain lock. */
    protected function installReferenceProject(bool $toolchain = true): void
    {
        $fixture = \dirname(__DIR__, 2) . '/Fixtures/sbom/';
        copy($fixture . 'manifest.json', $this->projectRoot . '/composer.json');
        copy($fixture . 'lock.json', $this->projectRoot . '/composer.lock');
        if ($toolchain) {
            mkdir($this->projectRoot . '/.kcode', 0o700);
            copy($fixture . 'toolchain-manifest.json', $this->projectRoot . '/.kcode/composer.json');
            copy($fixture . 'toolchain-lock.json', $this->projectRoot . '/.kcode/composer.lock');
        }
    }

    /** @return array<string, string> The environment of a run whose PHP also reads these settings */
    private function withSettings(string $ini): array
    {
        if (! is_dir($this->sandbox . '/ini')) {
            mkdir($this->sandbox . '/ini', 0o700);
        }
        file_put_contents($this->sandbox . '/ini/test.ini', $ini);
        // After the directories PHP scans already; an empty entry stands for the one it was built with.
        $scanned = getenv('PHP_INI_SCAN_DIR');

        return ['PHP_INI_SCAN_DIR' => (false === $scanned ? '' : $scanned) . PATH_SEPARATOR . $this->sandbox . '/ini'];
    }

    /** Stand-in docker: logs every call; `ps --quiet` prints an id only when marked running. */
    private function writeFakeDocker(): void
    {
        $this->writeScript('docker', <<<'SH'
            #!/bin/sh
            echo "docker $*" >> "$KCODE_FAKE_DOCKER_LOG"
            case " $* " in
              *" ps --status running --quiet "*) [ -f "$KCODE_FAKE_RUNNING" ] && echo 4f2c9a ;;
              *" up "*) touch "$KCODE_FAKE_RUNNING" ;;
            esac
            exit 0
            SH);
    }

    /**
     * Stand-in composer: logs every call and creates what `install` would write.
     * In `.kcode/` it also creates tool stubs that print their name and arguments.
     */
    private function writeFakeComposer(): void
    {
        $this->writeScript('composer', <<<'SH'
            #!/bin/sh
            echo "composer $*" >> "$KCODE_FAKE_COMPOSER_LOG"
            target="$PWD"
            for argument in "$@"; do
              case "$argument" in --working-dir=*) target="${argument#--working-dir=}" ;; esac
            done
            if [ "$1" = "install" ]; then
              mkdir -p "$target/vendor/bin"
              echo '<?php' > "$target/vendor/autoload.php"
              case "$target" in
                *.kcode)
                  [ -f "$target/composer.lock" ] || echo '{"packages": [], "content-hash": "resolved"}' > "$target/composer.lock"
                  for tool in phpunit phpstan psalm php-cs-fixer rector infection; do
                    printf '#!/bin/sh\necho "%s $*"\n' "$tool" > "$target/vendor/bin/$tool"
                    chmod +x "$target/vendor/bin/$tool"
                  done
                  ;;
              esac
            fi
            exit 0
            SH);
    }

    private function writeScript(string $name, string $content): void
    {
        $path = $this->sandbox . '/bin/' . $name;
        file_put_contents($path, $content . "\n");
        chmod($path, 0o755);
    }

    private function removeDirectory(string $directory): void
    {
        if (! is_dir($directory)) {
            return;
        }

        $items = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );

        foreach ($items as $item) {
            /** @var SplFileInfo $item */
            $item->isDir() && ! $item->isLink() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }

        rmdir($directory);
    }
}
