<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use FilesystemIterator;
use KaririCode\Devkit\Exception\DocumentationProvenanceException;
use SplFileInfo;
use UnexpectedValueException;

/** Enumerates every published regular file in an isolated, materialized output directory. */
final class PortalArtifactTree
{
    private const int MAX_ENTRIES = 50_000;

    /** @var list<string> */
    private array $directories = [''];

    /** @var array<string, PortalArtifactFile> */
    private array $files = [];

    private int $entries = 0;
    private int $bytes = 0;

    private function __construct(private readonly string $root) {}

    /** @return non-empty-list<PortalArtifactFile> */
    public static function inventory(string $root): array
    {
        return new self($root)->collect();
    }

    /** @return non-empty-list<PortalArtifactFile> */
    private function collect(): array
    {
        try {
            while ([] !== $this->directories) {
                $this->readDirectory(array_pop($this->directories));
            }
        } catch (UnexpectedValueException) {
            throw DocumentationProvenanceException::unsafeInventory();
        }
        if ([] === $this->files) {
            throw DocumentationProvenanceException::unsafeInventory();
        }
        ksort($this->files, SORT_STRING);

        return array_values($this->files);
    }

    private function readDirectory(string $relative): void
    {
        $path = '' === $relative ? $this->root : $this->root . '/' . $relative;
        self::assertDirectory($path);
        foreach (new FilesystemIterator($path, FilesystemIterator::SKIP_DOTS) as $file) {
            ++$this->entries;
            if ($this->entries > self::MAX_ENTRIES) {
                throw DocumentationProvenanceException::inventoryLimitExceeded();
            }
            if (! $file instanceof SplFileInfo) {
                throw DocumentationProvenanceException::unsafeInventory();
            }
            $key = ('' === $relative ? '' : $relative . '/') . $file->getFilename();
            $this->add($file, $key);
        }
    }

    private function add(SplFileInfo $file, string $key): void
    {
        if (! PortalInventoryPath::isValid($key)) {
            throw DocumentationProvenanceException::unsafeInventory();
        }
        if (! $file->isLink() && $file->isDir()) {
            $this->directories[] = $key;

            return;
        }
        $record = PortalFileDigest::measureArtifact($this->root, $key, PortalFileDigest::MAX_TOTAL_BYTES - $this->bytes);
        $this->bytes += $record->bytes;
        $this->files['/' . $key] = $record;
    }

    private static function assertDirectory(string $path): void
    {
        clearstatcache(true);
        $status = @lstat($path);
        if ('/' === $path || false === $status || 0o040000 !== ($status['mode'] & 0o170000) || realpath($path) !== $path) {
            throw DocumentationProvenanceException::unsafeInventory();
        }
    }
}
