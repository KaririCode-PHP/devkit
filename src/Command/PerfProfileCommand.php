<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use JsonException;
use KaririCode\Devkit\Core\Devkit;
use KaririCode\Devkit\Exception\DevkitException;
use KaririCode\Devkit\Exception\InvalidPerfProfileEvidenceException;
use KaririCode\Devkit\Exception\InvalidPerfProfileRequestException;
use KaririCode\Devkit\Exception\PerfProfilerUnavailableException;
use KaririCode\Devkit\Exception\PerfProfilingExecutionException;
use KaririCode\Devkit\Security\DocumentFile;
use KaririCode\Devkit\Security\Workspace;
use Override;
use RuntimeException;

/**
 * Collects bounded wall-clock stack samples in a trusted local PHP workload using Excimer.
 * The result is a CLI workload profile, not a Valgrind baseline or request/span attribution.
 *
 * @internal
 */
final class PerfProfileCommand extends AbstractPerformanceCommand
{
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
            $record = $this->profile(devkit: $devkit, script: $path, period: $period, directory: $directory);
        } catch (DevkitException|JsonException|RuntimeException $error) {
            $this->error($error->getMessage());

            return 2;
        } finally {
            if (null !== $directory) {
                Workspace::remove($directory);
            }
        }

        if (\in_array('--json', $arguments, true)) {
            $this->line(json_encode($record, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
        } else {
            $this->info(\sprintf('Collected %d stack records with Excimer at %d ms.', $record['sample_records'], $period));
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
        if (1 !== preg_match('/\A[0-9]{1,4}\z/', $value) || (int) $value < 2 || (int) $value > 1000) {
            throw InvalidPerfProfileRequestException::invalidPeriod();
        }

        return (int) $value;
    }

    /** @return array{sample_records: int, ...} */
    private function profile(Devkit $devkit, string $script, int $period, string $directory): array
    {
        $source = file_get_contents(__DIR__ . '/../../resources/quality/perf-profile.php');
        if (false === $source) {
            throw PerfProfilerUnavailableException::probeMissing();
        }

        $probe = $this->privateFile(directory: $directory, name: 'probe.php', bytes: $source);
        $this->privateFile(directory: $directory, name: 'period.txt', bytes: (string) $period);
        $digest = hash_file('sha256', $script);
        $result = $devkit->executor()->execute(toolName: 'excimer', command: [PHP_BINARY, '-d', 'auto_prepend_file=' . $probe, $script], inContainer: false, timeoutSeconds: 30);
        if (! $result->success) {
            throw match ($result->exitCode) {
                78 => PerfProfilerUnavailableException::extensionMissing(),
                124 => PerfProfilingExecutionException::deadlineExceeded(),
                default => PerfProfilingExecutionException::workloadFailed($result->exitCode),
            };
        }

        return $this->record(directory: $directory, digest: $digest, script: $script, period: $period);
    }

    /** @return array{sample_records: int, ...} */
    private function record(string $directory, string|false $digest, string $script, int $period): array
    {
        $record = $this->readProbe($directory . '/profile.json', $period);
        [$samples, $stacks] = $this->samples($record);
        if (false === $digest || $digest !== hash_file('sha256', $script)) {
            throw InvalidPerfProfileEvidenceException::workloadChanged();
        }

        return [
            'schema_version' => '1.0',
            'command' => $this->name(),
            'status' => 'collected',
            'workload_sha256' => $digest,
            'provider' => 'excimer',
            'provider_version' => $record['provider_version'] ?? null,
            'php_version' => $record['php_version'] ?? null,
            'period_ms' => $period,
            'sample_records' => $samples,
            'dropped_records' => $record['dropped_records'] ?? null,
            'stacks' => $stacks,
        ];
    }

    /** @return array<array-key, mixed> */
    private function readProbe(string $path, int $period): array
    {
        $bytes = DocumentFile::read($path, 524_288);
        $record = null === $bytes ? null : json_decode($bytes, true, flags: JSON_THROW_ON_ERROR);
        if (! \is_array($record) || 'excimer' !== ($record['provider'] ?? null) || $period !== ($record['period_ms'] ?? null)) {
            throw InvalidPerfProfileEvidenceException::unusableRecord();
        }

        return $record;
    }

    /**
     * @param array<array-key, mixed> $record
     * @return array{int, non-empty-array<array-key, mixed>}
     */
    private function samples(array $record): array
    {
        $samples = $record['sample_records'] ?? null;
        $stacks = $record['stacks'] ?? null;
        if (! \is_int($samples) || $samples < 1 || ! \is_array($stacks) || [] === $stacks) {
            throw InvalidPerfProfileEvidenceException::noValidSamples();
        }

        return [$samples, $stacks];
    }
}
