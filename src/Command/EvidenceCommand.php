<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use KaririCode\Devkit\Architecture\TrustedPolicyLoader;
use KaririCode\Devkit\Core\Devkit;
use KaririCode\Devkit\Core\DirectoryTree;
use KaririCode\Devkit\Core\ProcessExecutor;
use KaririCode\Devkit\Exception\EvidenceWorkspaceException;
use KaririCode\Devkit\Security\DocumentFile;
use KaririCode\Devkit\Security\PortalAdmissionResult;
use KaririCode\Devkit\Security\PortalHostAdmission;
use Override;
use Throwable;

/**
 * Reusable evidence analysis for Infection and PHPUnit artifacts.
 * Python 3 is optional and required only by this explicit host-mode command.
 */
final class EvidenceCommand extends AbstractCommand
{
    private const array TOOLS = [
        'inventory' => 'mutation-inventory.py',
        'execution-audit' => 'mutation-execution-audit.py',
        'duration-profile' => 'phpunit-duration-profile.py',
        'correlation' => 'mutation-test-correlation.py',
        'validate' => 'validate-mutation-evidence.py',
        'hotspots' => 'mutation-test-hotspots.py',
        'baseline-regression' => 'mutation-baseline-regression.py',
        'review-queue' => 'mutation-review-queue.py',
        'verify-manifest' => 'verify-mutation-manifest.py',
        'skip-audit' => 'mutation-skip-audit.py',
        'coverage-overlap' => 'coverage-overlap.py',
        'mutation-orchestrator' => 'mutation-orchestrator.py',
    ];

    private const array SUPPORT = ['mutation_runtime_profile.py'];

    private const array TESTS = [
        'test-mutation-inventory.py',
        'test-mutation-inventory-artifact.py',
        'test-mutation-execution-audit.py',
        'test-phpunit-duration-profile.py',
        'test-mutation-test-correlation.py',
        'test-validate-mutation-evidence.py',
        'test-mutation-test-hotspots.py',
        'test-mutation-baseline-regression.py',
        'test-mutation-review-queue.py',
        'test-verify-mutation-manifest.py',
        'test-mutation-skip-audit.py',
        'test-coverage-overlap-contracts.py',
        'test-mutation-orchestrator.py',
        'test-mutation-runtime-profile.py',
    ];

    #[Override]
    public function name(): string
    {
        return 'evidence';
    }

    #[Override]
    public function description(): string
    {
        return 'Analyze mutation and coverage evidence (optional Python 3, host mode)';
    }

    #[Override]
    public function help(): void
    {
        $this->line('Usage: kcode evidence <operation> [arguments...]');
        $this->line('Operations: ' . implode(', ', [...array_keys(self::TOOLS), 'self-test', 'architecture-policy-check', 'portal-scope-report', 'portal-build-report', 'portal-dependency-report', 'portal-review-report', 'portal-publication-report', 'portal-prepare', 'portal-complete']));
    }

    /** The arguments after the operation go to its Python script, `--help` included. */
    #[Override]
    public function forwardsArguments(): bool
    {
        return true;
    }

    #[Override]
    public function execute(Devkit $devkit, array $arguments): int
    {
        $operation = array_shift($arguments);
        if (null === $operation) {
            $this->help();

            return 0;
        }

        if (\in_array($operation, ['portal-scope-report', 'portal-build-report', 'portal-dependency-report', 'portal-review-report', 'portal-publication-report', 'portal-prepare', 'portal-complete'], true)) {
            return $this->evaluatePortal($operation, $arguments);
        }

        if ('architecture-policy-check' === $operation) {
            return $this->checkArchitecturePolicy($arguments);
        }

        return $this->executePython($devkit, $operation, $arguments);
    }

    /** @param list<string> $arguments */
    private function executePython(Devkit $devkit, string $operation, array $arguments): int
    {
        if ('self-test' !== $operation && ! isset(self::TOOLS[$operation])) {
            $this->error('Unknown evidence operation.');

            return 2;
        }

        if ('self-test' === $operation && [] !== $arguments) {
            $this->error('The evidence self-test does not accept arguments.');

            return 2;
        }

        $executor = $devkit->executor();
        if ($executor->isContainerized()) {
            $this->error('Evidence tools require host Python 3. Use --no-docker explicitly.');

            return 2;
        }

        $directory = sys_get_temp_dir() . '/kcode-evidence-' . bin2hex(random_bytes(16));
        if (! mkdir($directory, 0o700)) {
            throw EvidenceWorkspaceException::allocationFailed();
        }

        try {
            $this->materialize($directory);
            $scripts = 'self-test' === $operation ? self::TESTS : [self::TOOLS[$operation]];

            return $this->runScripts($executor, $directory, $scripts, $arguments);
        } finally {
            $this->removeWorkspace($directory);
        }
    }

    /**
     * Run the scripts in the workspace in order, and stop at the first that fails.
     *
     * @param list<string> $scripts
     * @param list<string> $arguments
     */
    private function runScripts(ProcessExecutor $executor, string $directory, array $scripts, array $arguments): int
    {
        foreach ($scripts as $script) {
            $code = $executor->passthru(['python3', '-B', $directory . '/' . $script, ...$arguments], inContainer: false);
            if (0 !== $code) {
                return $code;
            }
        }

        return 0;
    }

    private function materialize(string $directory): void
    {
        $resources = \dirname(__DIR__, 2) . '/resources/evidence/';
        foreach ([...array_values(self::TOOLS), ...self::SUPPORT, ...self::TESTS] as $script) {
            if (! copy($resources . $script, $directory . '/' . $script)) {
                throw EvidenceWorkspaceException::resourceUnavailable($script);
            }
        }
    }

    private function removeWorkspace(string $directory): void
    {
        DirectoryTree::remove($directory);
    }

    /** @param list<string> $arguments */
    private function evaluatePortal(string $operation, array $arguments): int
    {
        if (2 !== \count($arguments)) {
            $this->error('Usage: kcode evidence ' . $operation . ' <host-request-file> <trusted-sha256>');

            return 2;
        }

        try {
            $host = new PortalHostAdmission();
            $report = match ($operation) {
                'portal-scope-report' => $host->scopeReport($arguments[0], $arguments[1]),
                'portal-build-report' => $host->buildReport($arguments[0], $arguments[1]),
                'portal-dependency-report' => $host->dependencyReport($arguments[0], $arguments[1]),
                'portal-review-report' => $host->reviewReport($arguments[0], $arguments[1]),
                'portal-publication-report' => $host->publicationReport($arguments[0], $arguments[1]),
                default => null,
            };
            if (null !== $report) {
                $this->line($report);

                return 0;
            }
            $decision = 'portal-complete' === $operation
                ? $host->complete($arguments[0], $arguments[1]) : $host->prepare($arguments[0], $arguments[1]);
        } catch (Throwable) {
            $this->error('Portal preparation rejected: invalid or unverified host evidence.');

            return 2;
        }
        $this->line(json_encode([
            'schema_version' => '1.0',
            'result' => $decision->result->value,
            'context_digest' => $decision->contextDigest,
            'artifact_digest' => $decision->artifactDigest,
            'evidence_digest' => $decision->evidenceDigest,
            'decision_digest' => $decision->digest,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));

        $expected = 'portal-complete' === $operation ? PortalAdmissionResult::PublicationVerified : PortalAdmissionResult::ReadyForPromotion;

        return $expected === $decision->result ? 0 : 1;
    }

    /**
     * Preflight only: the digest must originate outside the candidate.
     *
     * @param list<string> $arguments
     */
    private function checkArchitecturePolicy(array $arguments): int
    {
        if (3 !== \count($arguments)) {
            $this->error('Usage: kcode evidence architecture-policy-check <policy-file> <trusted-sha256> <catalog-file>');

            return 2;
        }

        [$policyPath, $digest, $catalogPath] = $arguments;
        if (str_contains($policyPath, '://') || str_contains($catalogPath, '://')) {
            $this->error('Expected local policy and catalog paths.');

            return 2;
        }

        $policyBytes = DocumentFile::read($policyPath, 1_048_576);
        $catalogBytes = DocumentFile::read($catalogPath, 8_388_608);
        if (null === $policyBytes || null === $catalogBytes) {
            $this->error('Architecture policy or catalog missing, unreadable or too large.');

            return 2;
        }

        $policy = new TrustedPolicyLoader()->loadPlan(bytes: $policyBytes, trustedDigest: $digest, catalogBytes: $catalogBytes);
        if (null === $policy) {
            $this->error('Architecture policy preflight failed.');

            return 2;
        }

        $this->line('Architecture policy preflight passed; admission not assessed.');

        return 0;
    }
}
