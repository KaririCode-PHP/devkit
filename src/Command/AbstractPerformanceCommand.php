<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use const JSON_PRETTY_PRINT;
use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;

use KaririCode\Devkit\Core\CheckOutcome;
use KaririCode\Devkit\Core\Devkit;
use KaririCode\Devkit\Exception\PerformanceWorkspaceException;
use KaririCode\Devkit\Performance\PerformanceEvidence;
use KaririCode\Devkit\Performance\PerformanceEvidenceRecord;
use KaririCode\Devkit\Security\Workspace;
use KaririCode\Devkit\ValueObject\GitRevision;
use Override;

/**
 * Gives the `perf:*` commands what they share: the revision they checked, their evidence as JSON and a private
 * directory for the files that a measured run reads and writes.
 *
 * The PHP that runs the workload sees that directory too, in the container as on the host (ADR-027). No other user can
 * read the files in it, or plant the record a run writes back.
 *
 * @internal
 */
abstract class AbstractPerformanceCommand extends AbstractCommand
{
    /** The longest that git may take to name the commit. */
    private const int REVISION_SECONDS = 30;

    #[Override]
    public function requiresContainer(): bool
    {
        return true;
    }

    #[Override]
    public function supportsJson(): bool
    {
        return true;
    }

    /** Nothing was measured: 1 would say that the check ran and found something. */
    #[Override]
    public function failed(array $arguments, int $status): int
    {
        return CheckOutcome::Incomplete->exitCode();
    }

    /** The commit of the project; null when git cannot tell it. */
    protected function revision(Devkit $devkit): ?GitRevision
    {
        $result = $devkit->executor()->execute('git', ['git', 'rev-parse', '--verify', 'HEAD^{commit}'], inContainer: false, timeoutSeconds: self::REVISION_SECONDS);

        return $result->success ? GitRevision::trySha1(trim($result->stdout)) : null;
    }

    protected function printEvidence(PerformanceEvidence $evidence): int
    {
        $this->line(json_encode(PerformanceEvidenceRecord::fields($evidence), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));

        return $evidence->outcome->status()->exitCode();
    }

    /**
     * A new directory only the user can enter, for the files a run hands to PHP and those PHP writes back:
     * in the project's .kcode directory when PHP runs in a container (mounted at the same path), in the
     * system's temporary directory otherwise. The caller removes it with Workspace::remove().
     */
    protected function privateDirectory(Devkit $devkit): string
    {
        $parent = $devkit->executor()->isContainerized() ? $devkit->context()->devkitDir : sys_get_temp_dir();
        if (! is_dir($parent) && ! @mkdir($parent, Workspace::OWNER_ONLY, true) && ! is_dir($parent)) {
            throw PerformanceWorkspaceException::parentDirectoryFailed($parent);
        }

        return Workspace::create('kcode-perf-', [], $parent) ?? throw PerformanceWorkspaceException::privateDirectoryFailed($parent);
    }

    /** A new file of the private directory holding the bytes. */
    protected function privateFile(string $directory, string $name, string $bytes): string
    {
        $file = $directory . '/' . $name;
        if (false === @file_put_contents($file, $bytes, LOCK_EX)) {
            throw PerformanceWorkspaceException::fileWriteFailed($file);
        }

        return $file;
    }
}
