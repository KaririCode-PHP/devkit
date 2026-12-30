<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use KaririCode\Devkit\Architecture\TrustedPolicy;
use KaririCode\Devkit\Architecture\TrustedPolicyLoader;
use KaririCode\Devkit\Core\Devkit;
use KaririCode\Devkit\Core\DirectoryTree;
use KaririCode\Devkit\Core\ProcessExecutor;
use KaririCode\Devkit\Exception\EvidenceWorkspaceException;
use KaririCode\Devkit\Security\DocumentFile;
use KaririCode\Devkit\ValueObject\Sha256;
use Override;

/**
 * Reusable evidence analysis for Infection and PHPUnit artifacts.
 * Python 3 is optional and required only by this explicit host-mode command.
 *
 * @internal
 */
final class EvidenceCommand extends AbstractCommand
{
    /** The operation that runs the tests of the tools. */
    private const string SELF_TEST = 'self-test';

    /** The operation that checks an architecture policy, without a tool. */
    private const string POLICY_CHECK = 'architecture-policy-check';

    /** The Python script of each other operation. */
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
        $this->line('Operations: ' . implode(', ', [...array_keys(self::TOOLS), self::SELF_TEST, self::POLICY_CHECK]));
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

        if (self::POLICY_CHECK === $operation) {
            return $this->checkArchitecturePolicy($arguments);
        }

        if (self::SELF_TEST !== $operation && ! isset(self::TOOLS[$operation])) {
            $this->error('Unknown evidence operation.');

            return 2;
        }

        if (self::SELF_TEST === $operation && [] !== $arguments) {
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
            $scripts = self::SELF_TEST === $operation ? self::TESTS : [self::TOOLS[$operation]];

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

        $policyBytes = DocumentFile::read($policyPath, TrustedPolicyLoader::MAX_POLICY_BYTES);
        $catalogBytes = DocumentFile::read($catalogPath, TrustedPolicyLoader::MAX_CATALOG_BYTES);
        if (null === $policyBytes || null === $catalogBytes) {
            $this->error('Architecture policy or catalog missing, unreadable or too large.');

            return 2;
        }

        $trustedDigest = Sha256::tryFrom($digest);
        $policy = $trustedDigest instanceof Sha256 ? new TrustedPolicyLoader()->loadPlan(bytes: $policyBytes, trustedDigest: $trustedDigest, catalogBytes: $catalogBytes) : null;
        if (! $policy instanceof TrustedPolicy) {
            $this->error('Architecture policy preflight failed.');

            return 2;
        }

        $this->line('Architecture policy preflight passed; admission not assessed.');

        return 0;
    }
}
