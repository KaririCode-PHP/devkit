<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use KaririCode\Devkit\Exception\DocumentationProvenanceException;

/** Reads the candidate Git tree using the independently pinned host executable. */
final readonly class PortalGitTree
{
    private const int MAX_ENTRIES = 50_000;

    private function __construct(
        private string $checkout,
        private string $git,
        private string $format,
        private BoundedExecutor $executor,
    ) {}

    /** @return array<string, PortalTreeEntry> Absolute-relative keys prevent numeric key coercion. */
    public static function read(PortalScope $scope, string $revision, string $tree, string $git): array
    {
        $format = self::format($revision, $tree);
        if (ExecutableAdmission::Verified !== new ExecutableVerifier()->verify($git, $scope->policy->toolchain['git'] ?? '')) {
            throw DocumentationProvenanceException::untrustedGit();
        }
        clearstatcache(true);
        $metadata = $scope->checkout . '/.git';
        if (realpath($scope->checkout) !== $scope->checkout || ! is_dir($metadata) || realpath($metadata) !== $metadata) {
            throw DocumentationProvenanceException::candidateMismatch();
        }
        $reader = new self($scope->checkout, $git, $format, new BoundedExecutor());
        $reader->verifyCommit($revision, $tree);

        return $reader->readTree($tree);
    }

    private static function format(string $revision, string $tree): string
    {
        if (1 !== preg_match('/\A[0-9a-f]{40}(?:[0-9a-f]{24})?\z/', $revision)
            || \strlen($revision) !== \strlen($tree) || 1 !== preg_match('/\A[0-9a-f]+\z/', $tree)) {
            throw DocumentationProvenanceException::invalidRevision();
        }

        return 40 === \strlen($revision) ? 'sha1' : 'sha256';
    }

    private function verifyCommit(string $revision, string $tree): void
    {
        if ($revision . "\n" !== $this->run(['rev-parse', '--verify', 'HEAD^{commit}'])) {
            throw DocumentationProvenanceException::candidateMismatch();
        }
        $bytes = $this->run(['cat-file', 'commit', $revision]);
        if (! str_starts_with($bytes, 'tree ' . $tree . "\n") || ! hash_equals($revision, $this->objectHash('commit', $bytes))) {
            throw DocumentationProvenanceException::candidateMismatch();
        }
    }

    /** @param non-empty-list<string> $arguments */
    private function run(array $arguments): string
    {
        $result = $this->executor->execute(
            [$this->git, '--no-replace-objects', '--git-dir=' . $this->checkout . '/.git', '--work-tree=' . $this->checkout, ...$arguments],
            $this->checkout,
            ['LC_ALL' => 'C', 'GIT_CONFIG_NOSYSTEM' => '1', 'GIT_CONFIG_GLOBAL' => '/dev/null', 'GIT_NO_LAZY_FETCH' => '1', 'GIT_TERMINAL_PROMPT' => '0', 'GIT_OPTIONAL_LOCKS' => '0'],
            new ExecutionBudget(30_000, 16_777_216),
        );
        if (ExecutionOutcome::Completed !== $result->outcome || 0 !== $result->exitCode || '' !== $result->stderr) {
            throw DocumentationProvenanceException::commandFailed($arguments[0]);
        }

        return $result->stdout;
    }

    /** @return array<string, PortalTreeEntry> */
    private function readTree(string $tree): array
    {
        $output = $this->run(['ls-tree', '-r', '-t', '-z', '--full-tree', $tree]);
        if (! str_ends_with($output, "\0")) {
            throw DocumentationProvenanceException::malformedTreeEntry();
        }
        $records = explode("\0", substr($output, 0, -1));
        if (\count($records) > self::MAX_ENTRIES) {
            throw DocumentationProvenanceException::inventoryLimitExceeded();
        }

        $entries = [];
        $trees = ['/' => ''];
        foreach ($records as $record) {
            $this->append($this->parse($record, \strlen($tree)), $entries, $trees);
        }
        $this->verifyTrees($tree, $entries, $trees);

        return $entries;
    }

    private function parse(string $record, int $oidLength): PortalTreeEntry
    {
        if (1 !== preg_match('/\A(040000|100644|100755) (tree|blob) ([0-9a-f]+)\t(.+)\z/s', $record, $parts)
            || \strlen($parts[3]) !== $oidLength || ('040000' === $parts[1]) !== ('tree' === $parts[2])
            || ! PortalInventoryPath::isValid($parts[4])) {
            throw DocumentationProvenanceException::malformedTreeEntry();
        }

        return new PortalTreeEntry($parts[4], $parts[1], $parts[3]);
    }

    /**
     * @param array<string, PortalTreeEntry> $entries
     * @param array<string, string> $trees
     */
    private function append(PortalTreeEntry $entry, array &$entries, array &$trees): void
    {
        $key = '/' . $entry->path;
        $parent = \dirname($key);
        if (isset($entries[$key]) || ! isset($trees[$parent])) {
            throw DocumentationProvenanceException::malformedTreeEntry();
        }
        $entries[$key] = $entry;
        $binary = hex2bin($entry->oid);
        if (false === $binary) {
            throw DocumentationProvenanceException::malformedTreeEntry();
        }
        $trees[$parent] .= ltrim($entry->mode, '0') . ' ' . basename($key) . "\0" . $binary;
        if ($entry->isDirectory()) {
            $trees[$key] = '';
        }
    }

    /**
     * @param array<string, PortalTreeEntry> $entries
     * @param array<string, string> $trees
     */
    private function verifyTrees(string $root, array $entries, array $trees): void
    {
        foreach ($trees as $path => $bytes) {
            $expected = '/' === $path ? $root : ($entries[$path]->oid ?? '');
            if (! hash_equals($expected, $this->objectHash('tree', $bytes))) {
                throw DocumentationProvenanceException::candidateMismatch();
            }
        }
    }

    private function objectHash(string $type, string $bytes): string
    {
        return hash($this->format, $type . ' ' . \strlen($bytes) . "\0" . $bytes);
    }
}
