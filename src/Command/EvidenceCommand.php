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
use KaririCode\Devkit\Security\Workspace;
use KaririCode\Devkit\ValueObject\Sha256;
use Override;

/**
 * Analyses what Infection and PHPUnit left of their runs, with the Python scripts that kcode bundles (`kcode
 * evidence`).
 *
 * Only this command needs Python 3, and it runs on the host, not in the container. The preflight of an architecture
 * policy runs without it.
 *
 * @internal
 */
final class EvidenceCommand extends AbstractCommand
{
    /** The bundled modules that the scripts of the operations import. */
    private const array SUPPORT = ['mutation_runtime_profile.py'];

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
        $this->line('Operations: ' . implode(', ', array_column(EvidenceOperation::cases(), 'value')));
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
        $name = array_shift($arguments);
        if (null === $name) {
            $this->help();

            return 0;
        }

        $operation = EvidenceOperation::tryFrom($name);
        if (! $operation instanceof EvidenceOperation) {
            $this->error('Unknown evidence operation.');

            return 2;
        }

        if (EvidenceOperation::ArchitecturePolicyCheck === $operation) {
            return $this->checkArchitecturePolicy($arguments);
        }

        if (EvidenceOperation::SelfTest === $operation && [] !== $arguments) {
            $this->error('The evidence self-test does not accept arguments.');

            return 2;
        }

        $executor = $devkit->executor();
        if ($executor->isContainerized()) {
            $this->error('Evidence tools require host Python 3. Use --no-docker explicitly.');

            return 2;
        }

        $directory = sys_get_temp_dir() . '/kcode-evidence-' . bin2hex(random_bytes(16));
        if (! @mkdir($directory, Workspace::OWNER_ONLY)) {
            throw EvidenceWorkspaceException::allocationFailed();
        }

        try {
            $this->materialize($directory);

            return $this->runScripts($executor, $directory, $operation->scripts(), $arguments);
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
        foreach (self::bundled() as $script) {
            if (! @copy($resources . $script, $directory . '/' . $script)) {
                throw EvidenceWorkspaceException::resourceUnavailable($script);
            }
        }

        $helper = 'mutation-declarations.php';
        if (! @copy(\dirname(__DIR__, 2) . '/resources/quality/' . $helper, $directory . '/' . $helper)) {
            throw EvidenceWorkspaceException::resourceUnavailable($helper);
        }
    }

    /** @return list<string> Every bundled file: what the operations run, the modules it imports, and the tests of both */
    private static function bundled(): array
    {
        $files = [];
        foreach (EvidenceOperation::cases() as $operation) {
            $files = EvidenceOperation::SelfTest === $operation
                ? [...$files, ...self::SUPPORT, ...$operation->scripts()]
                : [...$files, ...$operation->scripts()];
        }

        return $files;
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
