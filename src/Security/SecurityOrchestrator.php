<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use KaririCode\Devkit\Exception\InvalidSecurityAdapterArgumentsException;
use KaririCode\Devkit\Exception\InvalidSecurityAdapterRegistrationException;
use KaririCode\Devkit\Exception\InvalidSecurityExecutionPlanException;
use Throwable;

/**
 * Trusted host integration only; no discovery, implicit install or untrusted execution.
 *
 * @internal
 */
final readonly class SecurityOrchestrator
{
    public function __construct(private PinnedProviderExecutor $executor = new PinnedProviderExecutor()) {}

    /** @return array{run_id: string, evidence: string, sha256: string, decision: array{passed: bool, reasons: list<string>}} */
    public function run(SecurityConfiguration $configuration, SecurityPolicy $policy, ScannedSource $source, ExecutionPlan $plan): array
    {
        $directory = $plan->directory;
        if ('Linux' !== PHP_OS_FAMILY || ! str_starts_with($directory, '/') || realpath($directory) !== $directory || ! is_dir($directory)
            || ! array_is_list($plan->adapters) || \count($plan->adapters) > 64) {
            throw InvalidSecurityExecutionPlanException::incompatibleHostOrInputs();
        }
        $this->validateEnvironment($configuration, $plan);
        $registered = $this->register($configuration, $plan->adapters);
        $context = new EvidenceContext($configuration, $policy, $source, bin2hex(random_bytes(16)));
        $scope = SecurityEvidence::scope($context);
        $reports = [];
        foreach ($registered as $id => $adapter) {
            $pin = $configuration->providers[$id];
            $origin = new ReportOrigin($id, $pin['version'], $pin['sha256'], $scope);
            if ($this->refusesTransport($configuration, $adapter)) {
                $reports[] = new ProviderScanReport($origin, ScanStatus::Error, []);

                continue;
            }
            $reports[] = $this->scan(
                $origin,
                new ProviderPin($pin['path'], $pin['sha256'], new ExecutionBudget($pin['timeout_ms'], $pin['output_bytes'])),
                $adapter,
                $this->providerPlan($configuration, $adapter, $plan),
            );
        }
        $bytes = SecurityEvidence::create($context, $reports);
        $digest = hash('sha256', $bytes);
        $decision = SecurityEvidence::verify($bytes, $digest, $context);

        return ['run_id' => $context->runId, 'evidence' => $bytes, 'sha256' => $digest, 'decision' => $decision];
    }

    /**
     * The adapters by provider id, in ascending order, once each is known to the configuration and appears once.
     * @param list<SecurityProviderAdapter> $adapters
     * @return array<string, SecurityProviderAdapter>
     */
    private function register(SecurityConfiguration $configuration, array $adapters): array
    {
        $registered = [];
        foreach ($adapters as $adapter) {
            if (! $adapter instanceof SecurityProviderAdapter) {
                throw InvalidSecurityAdapterRegistrationException::wrongType();
            }
            $id = $adapter->id();
            if (! isset($configuration->providers[$id]) || isset($registered[$id])) {
                throw InvalidSecurityAdapterRegistrationException::unknownOrDuplicateIdentifier();
            }
            $registered[$id] = $adapter;
        }
        ksort($registered, SORT_STRING);

        return $registered;
    }

    private function validateEnvironment(SecurityConfiguration $configuration, ExecutionPlan $plan): void
    {
        if (! $configuration->composerTransport instanceof ComposerTransport) {
            return;
        }
        foreach ($plan->environment as $name => $value) {
            if (! \in_array($name, ['PATH', 'HOME', 'COMPOSER_HOME', 'COMPOSER_ROOT_VERSION'], true) || str_contains($value, "\0")) {
                throw InvalidSecurityExecutionPlanException::incompatibleHostOrInputs();
            }
        }
    }

    private function refusesTransport(SecurityConfiguration $configuration, SecurityProviderAdapter $adapter): bool
    {
        return $configuration->composerTransport instanceof ComposerTransport
            && $adapter instanceof ComposerAuditAdapter
            && null !== $adapter->governedTransportRefusal();
    }

    /** Scope the execution plan to the official Composer adapter and the owner-declared transport. */
    private function providerPlan(SecurityConfiguration $configuration, SecurityProviderAdapter $adapter, ExecutionPlan $plan): ExecutionPlan
    {
        if (! $adapter instanceof ComposerAuditAdapter || ! $configuration->composerTransport instanceof ComposerTransport) {
            return $plan;
        }

        return new ExecutionPlan($plan->directory, [$adapter], $plan->environment + $configuration->composerTransport->environment());
    }

    private function scan(ReportOrigin $origin, ProviderPin $pin, SecurityProviderAdapter $adapter, ExecutionPlan $plan): ProviderScanReport
    {
        $status = ScanStatus::Error;
        $findings = [];

        try {
            $arguments = $adapter->arguments();
            if (! array_is_list($arguments)) {
                throw InvalidSecurityAdapterArgumentsException::notAList();
            }
            if (! array_all($arguments, $this->admissibleArgument(...))) {
                throw InvalidSecurityAdapterArgumentsException::inadmissibleArgument();
            }
            $result = $this->executor->execute($pin, $arguments, $plan->directory, $plan->environment);
            if ($result instanceof ExecutableAdmission) {
                $status = ScanStatus::Unavailable;
            } elseif (ExecutionOutcome::Timeout === $result->outcome) {
                $status = ScanStatus::Timeout;
            } elseif (ExecutionOutcome::Completed === $result->outcome && null !== $result->exitCode) {
                $findings = $adapter->normalize($result);
                $status = ScanStatus::Complete;
            }

            return new ProviderScanReport($origin, $status, $findings);
        } catch (Throwable) {
            // Exception text can contain secrets. Never admit a partial report.
            return new ProviderScanReport($origin, ScanStatus::Error, []);
        }
    }

    /** An adapter is held to its declared list of strings at run time too: a string without a NUL byte. */
    private function admissibleArgument(mixed $argument): bool
    {
        return \is_string($argument) && ! str_contains($argument, "\0");
    }
}
