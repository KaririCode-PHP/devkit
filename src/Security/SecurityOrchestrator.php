<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use InvalidArgumentException;
use Throwable;

/** Trusted host integration only; no discovery, implicit install or untrusted execution. */
final readonly class SecurityOrchestrator
{
    public function __construct(private PinnedProviderExecutor $executor = new PinnedProviderExecutor())
    {
    }

    /**
     * @param list<SecurityProviderAdapter> $adapters Independently trusted adapters
     * @return array{run_id: string, evidence: string, sha256: string, decision: array{passed: bool, reasons: list<string>}}
     */
    public function run(SecurityConfiguration $configuration, SecurityPolicy $policy, string $directory, string $revision, string $sourceDigest, bool $dirty, array $adapters): array
    {
        if ('Linux' !== PHP_OS_FAMILY || ! str_starts_with($directory, '/') || realpath($directory) !== $directory || ! is_dir($directory)
            || ! array_is_list($adapters) || \count($adapters) > 64) {
            throw new InvalidArgumentException('Invalid security execution plan.');
        }
        $registered = [];
        foreach ($adapters as $adapter) {
            if (! $adapter instanceof SecurityProviderAdapter) {
                throw new InvalidArgumentException('Invalid security adapter.');
            }
            $id = $adapter->id();
            if (! isset($configuration->providers[$id]) || isset($registered[$id])) {
                throw new InvalidArgumentException('Unknown or duplicate security adapter.');
            }
            $registered[$id] = $adapter;
        }
        ksort($registered, SORT_STRING);
        $runId = bin2hex(random_bytes(16));
        $scope = SecurityEvidence::scope($configuration, $policy, $revision, $sourceDigest, $dirty, $runId);
        $reports = [];
        foreach ($registered as $id => $adapter) {
            $pin = $configuration->providers[$id];
            $reports[] = $this->scan($id, $pin, $scope, $directory, $adapter);
        }
        $bytes = SecurityEvidence::create($configuration, $policy, $revision, $sourceDigest, $dirty, $runId, $reports);
        $digest = hash('sha256', $bytes);
        $decision = SecurityEvidence::verify($bytes, $digest, $configuration, $policy, $revision, $sourceDigest, $dirty, $runId);

        return ['run_id' => $runId, 'evidence' => $bytes, 'sha256' => $digest, 'decision' => $decision];
    }

    /**
     * Run only on a protected exported source tree matching an independently trusted digest.
     * @param list<SecurityProviderAdapter> $adapters
     * @return array{run_id: string, evidence: string, sha256: string, decision: array{passed: bool, reasons: list<string>}}
     */
    public function runMeasured(SecurityConfiguration $configuration, SecurityPolicy $policy, string $directory, string $revision, string $expectedSourceDigest, bool $dirty, array $adapters): array
    {
        $measurement = new ProtectedSourceMeasurement();
        if (! hash_equals($expectedSourceDigest, $measurement->measure($directory))) {
            throw new InvalidArgumentException('Source measurement does not match expected digest.');
        }
        $result = $this->run($configuration, $policy, $directory, $revision, $expectedSourceDigest, $dirty, $adapters);
        if (! hash_equals($expectedSourceDigest, $measurement->measure($directory))) {
            throw new InvalidArgumentException('Source measurement changed during scan.');
        }

        return $result;
    }

    /** @param array{version: string, path: string, sha256: string, timeout_ms: int, output_bytes: int} $pin */
    private function scan(string $id, array $pin, string $scope, string $directory, SecurityProviderAdapter $adapter): ProviderScanReport
    {
        $status = ScanStatus::Error;
        $findings = [];

        try {
            $arguments = $adapter->arguments();
            if (! array_is_list($arguments)) {
                throw new InvalidArgumentException('Invalid adapter arguments.');
            }
            foreach ($arguments as $argument) {
                if (! \is_string($argument) || str_contains($argument, "\0")) {
                    throw new InvalidArgumentException('Invalid adapter argument.');
                }
            }
            $result = $this->executor->execute($pin['path'], $pin['sha256'], $arguments, $directory, [], $pin['timeout_ms'], $pin['output_bytes']);
            if ($result instanceof ExecutableAdmission) {
                $status = ScanStatus::Unavailable;
            } elseif (ExecutionOutcome::Timeout === $result->outcome) {
                $status = ScanStatus::Timeout;
            } elseif (ExecutionOutcome::Completed === $result->outcome && null !== $result->exitCode) {
                $findings = $adapter->normalize($result);
                $status = ScanStatus::Complete;
            }

            return new ProviderScanReport($id, $pin['version'], $pin['sha256'], $scope, $status, $findings);
        } catch (Throwable) {
            // Exception text can contain secrets. Never admit a partial report.
            return new ProviderScanReport($id, $pin['version'], $pin['sha256'], $scope, ScanStatus::Error, []);
        }
    }
}
