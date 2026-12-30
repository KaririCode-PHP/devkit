<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use KaririCode\Devkit\Exception\InvalidSecurityAdapterArgumentsException;
use KaririCode\Devkit\Exception\InvalidSecurityAdapterRegistrationException;
use KaririCode\Devkit\Exception\InvalidSecurityExecutionPlanException;
use KaririCode\Devkit\ValueObject\Sha256;
use Throwable;

/**
 * Trusted host integration only; no discovery, implicit install or untrusted execution.
 *
 * @internal
 */
final readonly class SecurityOrchestrator
{
    public function __construct(private PinnedProviderExecutor $executor = new PinnedProviderExecutor()) {}

    /** Runs every adapter of the plan, and records what they report as evidence that the owner policy decides. */
    public function run(SecurityConfiguration $configuration, SecurityPolicy $policy, ScannedSource $source, ExecutionPlan $plan): ScanResult
    {
        $directory = $plan->directory;
        if ('Linux' !== PHP_OS_FAMILY || ! str_starts_with($directory, '/') || realpath($directory) !== $directory || ! is_dir($directory)
            || ! array_is_list($plan->adapters) || \count($plan->adapters) > SecurityConfiguration::MAX_PROVIDERS) {
            throw InvalidSecurityExecutionPlanException::incompatibleHostOrInputs();
        }
        $this->validateEnvironment($configuration, $plan);
        $registered = $this->register($configuration, $plan->adapters);
        $context = new EvidenceContext($configuration, $policy, $source, RunId::random());
        $scope = SecurityEvidence::scope($context);
        $reports = [];
        foreach ($registered as $id => $adapter) {
            $provider = $configuration->providers[$id];
            $origin = new ReportOrigin($id, $provider->version, $provider->pin->sha256, $scope);
            $reports[] = $this->refusesTransport($configuration, $adapter)
                ? new ProviderScanReport($origin, ScanStatus::Error, [])
                : $this->scan($origin, $provider->pin, $adapter, $this->providerPlan($configuration, $adapter, $plan));
        }
        $bytes = SecurityEvidence::create($context, $reports);
        $digest = Sha256::of($bytes);
        $decision = SecurityEvidence::verify($bytes, $digest, $context);

        return new ScanResult($context->runId, $source, $bytes, $digest, SecurityEvidence::reports($bytes), $decision);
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
