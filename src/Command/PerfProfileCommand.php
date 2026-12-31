<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use JsonException;
use KaririCode\Devkit\Core\Decoded;
use KaririCode\Devkit\Core\Devkit;
use KaririCode\Devkit\Core\ProcessExecutor;
use KaririCode\Devkit\Exception\DevkitException;
use KaririCode\Devkit\Exception\PerfProfilerUnavailableException;
use KaririCode\Devkit\Performance\ProfileRequest;
use KaririCode\Devkit\Performance\StackProfile;
use KaririCode\Devkit\Performance\StackProfileReader;
use KaririCode\Devkit\Performance\StackProfileRecord;
use KaririCode\Devkit\Security\DocumentFile;
use KaririCode\Devkit\Security\Workspace;
use KaririCode\Devkit\ValueObject\Refusal;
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

    /** The period without `--period-ms`, as that option writes it. */
    private const string DEFAULT_PERIOD_MS = '10';

    /** Why a file that is there is not profiled. */
    private const string NOT_ALLOWED = 'Profile a readable PHP script inside the current Composer project.';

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
        return 'kcode perf:profile <script.php> [--period-ms=10] [--json]';
    }

    #[Override]
    public function requiresContainer(): bool
    {
        return false;
    }

    #[Override]
    public function execute(Devkit $devkit, array $arguments): int
    {
        try {
            $request = $this->request($devkit, $arguments);
            $profile = $request instanceof Refusal ? $request : $this->profile($devkit, $request);
        } catch (DevkitException|JsonException|RuntimeException $error) {
            $this->error($error->getMessage());

            return 2;
        }
        if ($request instanceof Refusal || $profile instanceof Refusal) {
            return $this->refuse($request instanceof Refusal ? $request : $profile, 2);
        }

        if ($request->json) {
            $this->line(json_encode(StackProfileRecord::fields($profile), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
        } else {
            $this->info(\sprintf('Collected %d stack records with Excimer at %d ms.', $profile->sampleRecords, $profile->periodMs));
        }

        return 0;
    }

    /** @param list<string> $arguments */
    private function request(Devkit $devkit, array $arguments): ProfileRequest|Refusal
    {
        if ($devkit->executor()->isContainerized()) {
            return new Refusal('Stack collection currently requires --no-docker.');
        }

        $files = $this->positional($arguments);
        $period = $this->option($arguments, 'period-ms');
        $known = [...$files, '--json', '--period-ms=' . ($period ?? '')];
        if (1 !== \count($files) || \count($arguments) !== \count(array_unique($arguments)) || [] !== array_diff($arguments, $known)) {
            return new Refusal('Usage: ' . $this->usage());
        }
        $script = $this->projectFile($devkit->context()->projectRoot, $files[0]);
        if ($script instanceof Refusal) {
            return $script;
        }
        $milliseconds = $this->milliseconds($period ?? self::DEFAULT_PERIOD_MS);

        return null === $milliseconds
            ? new Refusal('The profiling period must be an integer from 2 to 1000 ms.')
            : new ProfileRequest($script, $milliseconds, json: \in_array('--json', $arguments, true));
    }

    private function projectFile(string $project, string $file): string|Refusal
    {
        $root = realpath($project);
        if (false === $root) {
            return new Refusal('The Composer project root could not be resolved.');
        }

        $path = realpath($root . DIRECTORY_SEPARATOR . $file);
        if (false === $path) {
            return new Refusal('The PHP workload could not be resolved.');
        }

        if (! str_starts_with($path, $root . DIRECTORY_SEPARATOR) || ! str_ends_with($path, '.php')
            || ! is_file($path) || ! is_readable($path)) {
            return new Refusal(self::NOT_ALLOWED);
        }

        return $path;
    }

    /** The period that the text writes; null when it is not one that the probe takes. */
    private function milliseconds(string $period): ?int
    {
        $value = 1 === preg_match('/\A[0-9]{1,4}\z/', $period) ? (int) $period : 0;

        return $value < self::MIN_PERIOD_MS || $value > self::MAX_PERIOD_MS ? null : $value;
    }

    private function profile(Devkit $devkit, ProfileRequest $request): StackProfile|Refusal
    {
        $directory = $this->privateDirectory($devkit);

        try {
            return $this->collect($devkit, $request, $directory);
        } finally {
            Workspace::remove($directory);
        }
    }

    private function collect(Devkit $devkit, ProfileRequest $request, string $directory): StackProfile|Refusal
    {
        $source = @file_get_contents(__DIR__ . '/../../resources/quality/perf-profile.php');
        if (false === $source) {
            throw PerfProfilerUnavailableException::probeMissing();
        }

        $probe = $this->privateFile(directory: $directory, name: 'probe.php', bytes: $source);
        $this->privateFile(directory: $directory, name: 'period.txt', bytes: (string) $request->periodMs);
        $digest = Sha256::ofFile($request->script);
        if (! $digest instanceof Sha256) {
            return new Refusal(self::NOT_ALLOWED);
        }
        $result = $devkit->executor()->execute(toolName: StackProfile::PROVIDER, command: [PHP_BINARY, '-d', 'auto_prepend_file=' . $probe, $request->script], inContainer: false, timeoutSeconds: self::WORKLOAD_SECONDS);
        if (! $result->success) {
            return new Refusal(match ($result->exitCode) {
                self::EXTENSION_MISSING => 'Excimer is not loaded in the workload PHP interpreter.',
                ProcessExecutor::TIMED_OUT => \sprintf('The profiling workload exceeded %d seconds; evidence is incomplete.', self::WORKLOAD_SECONDS),
                default => \sprintf('The profiling workload exited with status %d; evidence is incomplete.', $result->exitCode),
            });
        }

        $bytes = DocumentFile::read($directory . '/profile.json', self::PROFILE_BYTES);
        $record = null === $bytes ? null : Decoded::array(json_decode($bytes, true, flags: JSON_THROW_ON_ERROR));
        $profile = StackProfileReader::read($record ?? [], $request->periodMs, $digest);

        return $this->isStill($digest, $request->script) ? $profile : new Refusal('The workload changed during collection; evidence is incomplete.');
    }

    /** Whether the script is still the one that the digest names. */
    private function isStill(Sha256 $digest, string $script): bool
    {
        $now = Sha256::ofFile($script);

        return $now instanceof Sha256 && $digest->equals($now);
    }
}
