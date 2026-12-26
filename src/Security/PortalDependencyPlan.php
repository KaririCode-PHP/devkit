<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use KaririCode\Devkit\Exception\InvalidTrustedPolicyException;

/** Independently enrolled dependency driver, plan bytes and toolchain inputs. */
final readonly class PortalDependencyPlan
{
    public function __construct(
        public string $verifier,
        public string $driver,
        public string $driverDigest,
        public string $configuration,
        public string $configurationDigest,
        public string $evidenceDirectory,
        public string $toolchainManifestDigest,
        public string $toolchainLockDigest,
        public ExecutionBudget $budget,
    ) {}

    /**
     * @param array<string, string> $tools
     * @param array<string, string> $environment
     */
    public function digest(PortalEvidenceContext $context, array $tools, array $environment): string
    {
        $context->registry->verifierDigest('dependencies', $this->verifier);
        ksort($tools, SORT_STRING);
        ksort($environment, SORT_STRING);

        return hash('sha256', json_encode([
            'schema_version' => '1.0',
            'control' => 'dependencies',
            'context_digest' => $context->digest,
            'verifier' => $this->verifier,
            'driver' => $this->driver,
            'driver_digest' => $this->driverDigest,
            'configuration' => $this->configuration,
            'configuration_digest' => $this->configurationDigest,
            'evidence_directory' => $this->evidenceDirectory,
            'toolchain_manifest_digest' => $this->toolchainManifestDigest,
            'toolchain_lock_digest' => $this->toolchainLockDigest,
            'tools' => $tools,
            'environment' => $environment,
            'timeout_ms' => $this->budget->timeoutMs,
            'output_bytes' => $this->budget->outputBytes,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
    }

    public function verifyInputs(PortalScope $scope): void
    {
        foreach ([$this->driver => $this->driverDigest, $this->configuration => $this->configurationDigest] as $path => $digest) {
            if (str_starts_with($path, $scope->checkout . '/') || ! hash_equals($digest, PortalDependencyReport::fileDigest($path))) {
                throw InvalidTrustedPolicyException::invalidProperty();
            }
        }
        if ($this->driver === $this->configuration || str_starts_with($this->evidenceDirectory, $scope->checkout . '/')
            || $this->evidenceDirectory === $scope->checkout || realpath(\dirname($this->evidenceDirectory)) !== \dirname($this->evidenceDirectory)
            || ! preg_match('/\A[0-9a-f]{64}\z/', $this->toolchainManifestDigest)
            || ! preg_match('/\A[0-9a-f]{64}\z/', $this->toolchainLockDigest)) {
            throw InvalidTrustedPolicyException::invalidProperty();
        }
    }
}
