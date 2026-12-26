<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use FilesystemIterator;
use KaririCode\Devkit\Exception\DocumentationProvenanceException;
use SplFileInfo;
use UnexpectedValueException;

/**
 * Pre-build inventory of a host-owned, isolated checkout. Repository identity, commit and
 * tree are supplied by the authenticated caller; this is not a filesystem snapshot or a verdict.
 */
final readonly class PortalInventory
{
    public string $digest;

    /** @param list<PortalInventoryFile> $files */
    private function __construct(
        public string $repository,
        public string $revision,
        public string $tree,
        public string $ownerDigest,
        public string $gitDigest,
        public array $files,
    ) {
        $this->digest = hash('sha256', json_encode([
            'schema_version' => '1.0',
            'profile' => PortalPolicy::PROFILE,
            'repository' => $repository,
            'revision' => $revision,
            'tree' => $tree,
            'owner_digest' => $ownerDigest,
            'git_digest' => $gitDigest,
            'files' => $files,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }

    public static function capture(PortalScope $scope, string $revision, string $tree, string $git): self
    {
        $entries = PortalGitTree::read($scope, $revision, $tree, $git);
        $files = self::measure($scope, $entries, true);

        return new self($scope->policy->repository, $revision, $tree, $scope->ownerDigest, $scope->policy->toolchain['git'], $files);
    }

    /** Rechecks tracked inputs after execution; generated files are allowed only in this phase. */
    public function verifyAfterBuild(PortalScope $scope, string $git): void
    {
        $entries = PortalGitTree::read($scope, $this->revision, $this->tree, $git);
        $files = self::measure($scope, $entries, false);
        $actual = new self($scope->policy->repository, $this->revision, $this->tree, $scope->ownerDigest, $scope->policy->toolchain['git'], $files);
        if (! hash_equals($this->digest, $actual->digest)) {
            throw DocumentationProvenanceException::candidateMismatch();
        }
    }

    /**
     * @param array<string, PortalTreeEntry> $entries
     * @return list<PortalInventoryFile>
     */
    private static function measure(PortalScope $scope, array $entries, bool $pristine): array
    {
        if ($pristine) {
            self::checkDirectory($scope->checkout, '', $entries);
        }
        $files = [];
        $bytes = 0;
        ksort($entries, SORT_STRING);
        foreach ($entries as $entry) {
            if ($entry->isDirectory()) {
                if ($pristine) {
                    self::checkDirectory($scope->checkout, $entry->path, $entries);
                }

                continue;
            }
            $file = PortalFileDigest::measure($scope->checkout, $entry, self::content($scope, $entry->path), PortalFileDigest::MAX_TOTAL_BYTES - $bytes);
            $bytes += $file->bytes;
            $files[] = $file;
        }
        if ($pristine) {
            self::checkDeclaredInputs($scope, $entries);
        }

        return $files;
    }

    /** @param array<string, PortalTreeEntry> $entries */
    private static function checkDeclaredInputs(PortalScope $scope, array $entries): void
    {
        $manifest = $entries[substr($scope->manifest, \strlen($scope->checkout))] ?? null;
        $lock = $entries[substr($scope->lock, \strlen($scope->checkout))] ?? null;
        if (null === $manifest || null === $lock || $manifest->isDirectory() || $lock->isDirectory()
            || file_exists($scope->output) || is_link($scope->output)) {
            throw DocumentationProvenanceException::unsafeInventory();
        }
    }

    /** @param array<string, PortalTreeEntry> $entries */
    private static function checkDirectory(string $checkout, string $relative, array $entries): void
    {
        $path = '' === $relative ? $checkout : $checkout . '/' . $relative;
        clearstatcache(true);
        if (! is_dir($path) || realpath($path) !== $path) {
            throw DocumentationProvenanceException::unsafeInventory();
        }

        try {
            foreach (new FilesystemIterator($path, FilesystemIterator::SKIP_DOTS) as $file) {
                if (! $file instanceof SplFileInfo) {
                    throw DocumentationProvenanceException::unsafeInventory();
                }
                $key = ('' === $relative ? '' : '/' . $relative) . '/' . $file->getFilename();
                if ('/.git' !== $key && ! isset($entries[$key])) {
                    throw DocumentationProvenanceException::unsafeInventory();
                }
            }
        } catch (UnexpectedValueException) {
            throw DocumentationProvenanceException::unsafeInventory();
        }
    }

    private static function content(PortalScope $scope, string $relative): bool
    {
        return ('.' === $scope->policy->projectRoot || str_starts_with($relative, $scope->policy->projectRoot . '/'))
            && \in_array(strtolower(pathinfo($relative, PATHINFO_EXTENSION)), $scope->policy->sourceFormats, true);
    }
}
