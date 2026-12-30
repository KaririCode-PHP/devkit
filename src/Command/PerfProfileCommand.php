<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use JsonException;
use KaririCode\Devkit\Core\Decoded;
use KaririCode\Devkit\Core\Devkit;
use KaririCode\Devkit\Core\ProcessExecutor;
use KaririCode\Devkit\Exception\DevkitException;
use KaririCode\Devkit\Exception\InvalidPerfProfileEvidenceException;
use KaririCode\Devkit\Exception\InvalidPerfProfileRequestException;
use KaririCode\Devkit\Exception\PerfProfilerUnavailableException;
use KaririCode\Devkit\Exception\PerfProfilingExecutionException;
use KaririCode\Devkit\Performance\StackProfile;
use KaririCode\Devkit\Performance\StackProfileReader;
use KaririCode\Devkit\Performance\StackProfileRecord;
use KaririCode\Devkit\Security\DocumentFile;
use KaririCode\Devkit\Security\Workspace;
use KaririCode\Devkit\ValueObject\Sha256;
use Override;
use RuntimeException;

/**
 * Shows where a PHP script of the project spends its time, from the wall-clock stack samples that Excimer collects
 * (`kcode perf:profile`).
 *
 * The script has to be trusted, and its run has a time limit. The result describes one run on the command line: it is
 * no Valgrind baseline, and attributes nothing to a request or a span.
 *
 * @internal
 */
final class PerfProfileCommand extends AbstractPerformanceCommand
{
    private const int MIN_PERIOD_MS = 2;
    private const int MAX_PERIOD_MS = 1000;

    /** Exit status of the bundled probe when PHP does not have Excimer. */
    private const int EXTENSION_MISSING = 78;

    /** The largest profile that is read: 512 KiB. */
    private const int PROFILE_BYTES = 524_288;

    /** The longest that a workload may run. */
    private const int WORKLOAD_SECONDS = 30;

    #[Override]
    public function name(): string
    {
        return 'perf:profile';
    }

    #[Override]
    public function description(): string
    {
        return 'Collect real PHP stack samples from a local workload using Excimer';
    }

    #[Override]
    protected function usage(): string
    {
        return InvalidPerfProfileRequestException::USAGE;
    }

    #[Override]
    public function requiresContainer(): bool
    {
        return false;
    }

    #[Override]
    public function execute(Devkit $devkit, array $arguments): int
    {
        $directory = null;

        try {
            $path = $this->source($devkit, $arguments);
            $period = $this->period($arguments);
            $directory = $this->privateDirectory($devkit);
            $profile = $this->profile(devkit: $devkit, script: $path, period: $period, directory: $directory);
        } catch (DevkitException|JsonException|RuntimeException $error) {
            $this->error($error->getMessage());

            return 2;
        } finally {
            if (null !== $directory) {
                Workspace::remove($directory);
            }
        }

        if (\in_array('--json', $arguments, true)) {
            $this->line(json_encode(StackProfileRecord::fields($profile), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
        } else {
            $this->info(\sprintf('Collected %d stack records with Excimer at %d ms.', $profile->sampleRecords, $profile->periodMs));
        }

        return 0;
    }

    /** @param list<string> $arguments */
    private function source(Devkit $devkit, array $arguments): string
    {
        if ($devkit->executor()->isContainerized()) {
            throw InvalidPerfProfileRequestException::containerNotSupported();
        }

        $files = $this->positional($arguments);
        $period = $this->option($arguments, 'period-ms');
        $known = [...$files, '--json', '--period-ms=' . ($period ?? '')];
        if (1 !== \count($files) || \count($arguments) !== \count(array_unique($arguments)) || [] !== array_diff($arguments, $known)) {
            throw InvalidPerfProfileRequestException::invalidInvocation();
        }

        return $this->projectFile($devkit->context()->projectRoot, $files[0]);
    }

    private function projectFile(string $project, string $file): string
    {
        $root = realpath($project);
        if (false === $root) {
            throw InvalidPerfProfileRequestException::projectRootUnresolved();
        }

        $path = realpath($root . DIRECTORY_SEPARATOR . $file);
        if (false === $path) {
            throw InvalidPerfProfileRequestException::workloadUnresolved();
        }

        if (! str_starts_with($path, $root . DIRECTORY_SEPARATOR) || ! str_ends_with($path, '.php')
            || ! is_file($path) || ! is_readable($path)) {
            throw InvalidPerfProfileRequestException::workloadNotAllowed();
        }

        return $path;
    }

    /** @param list<string> $arguments */
    private function period(array $arguments): int
    {
        $value = $this->option($arguments, 'period-ms') ?? '10';
        if (1 !== preg_match('/\A[0-9]{1,4}\z/', $value) || (int) $value < self::MIN_PERIOD_MS || (int) $value > self::MAX_PERIOD_MS) {
            throw InvalidPerfProfileRequestException::invalidPeriod();
        }

        return (int) $value;
    }

    private function profile(Devkit $devkit, string $script, int $period, string $directory): StackProfile
    {
        $source = @file_get_contents(__DIR__ . '/../../resources/quality/perf-profile.php');
        if (false === $source) {
            throw PerfProfilerUnavailableException::probeMissing();
        }

        $probe = $this->privateFile(directory: $directory, name: 'probe.php', bytes: $source);
        $this->privateFile(directory: $directory, name: 'period.txt', bytes: (string) $period);
        $digest = Sha256::ofFile($script) ?? throw InvalidPerfProfileRequestException::workloadNotAllowed();
        $result = $devkit->executor()->execute(toolName: StackProfile::PROVIDER, command: [PHP_BINARY, '-d', 'auto_prepend_file=' . $probe, $script], inContainer: false, timeoutSeconds: self::WORKLOAD_SECONDS);
        if (! $result->success) {
            throw match ($result->exitCode) {
                self::EXTENSION_MISSING => PerfProfilerUnavailableException::extensionMissing(),
                ProcessExecutor::TIMED_OUT => PerfProfilingExecutionException::deadlineExceeded(self::WORKLOAD_SECONDS),
                default => PerfProfilingExecutionException::workloadFailed($result->exitCode),
            };
        }

        $bytes = DocumentFile::read($directory . '/profile.json', self::PROFILE_BYTES);
        $record = null === $bytes ? null : Decoded::array(json_decode($bytes, true, flags: JSON_THROW_ON_ERROR));
        $profile = StackProfileReader::read($record ?? [], $period, $digest);
        if (! $this->isStill($digest, $script)) {
            throw InvalidPerfProfileEvidenceException::workloadChanged();
        }

        return $profile;
    }

    /** Whether the script is still the one that the digest names. */
    private function isStill(Sha256 $digest, string $script): bool
    {
        $now = Sha256::ofFile($script);

        return $now instanceof Sha256 && $digest->equals($now);
    }
}
