<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use Generator;
use KaririCode\Devkit\Exception\DocumentationProvenanceException;

/** Measures a regular file without Git filters or unbounded reads. */
final readonly class PortalFileDigest
{
    public const int MAX_FILE_BYTES = 67_108_864;
    public const int MAX_TOTAL_BYTES = 536_870_912;

    public static function measure(string $checkout, PortalTreeEntry $entry, bool $content, int $remaining): PortalInventoryFile
    {
        $path = $checkout . '/' . $entry->path;
        $before = self::metadata($path, $remaining);
        if (('100755' === $entry->mode) !== (0 !== ($before['mode'] & 0o100))) {
            throw DocumentationProvenanceException::unsafeInventory();
        }

        return new PortalInventoryFile($entry->path, self::read($path, $before, $entry->oid), $before['size'], $entry->mode, $content);
    }

    public static function measureArtifact(string $root, string $relative, int $remaining): PortalArtifactFile
    {
        if (! PortalInventoryPath::isValid($relative)) {
            throw DocumentationProvenanceException::unsafeInventory();
        }
        $path = $root . '/' . $relative;
        $before = self::metadata($path, $remaining);

        return new PortalArtifactFile($relative, self::read($path, $before, null), $before['size']);
    }

    /** @return array<array-key, int> */
    private static function metadata(string $path, int $remaining): array
    {
        clearstatcache(true);
        $before = @lstat($path);
        if (false === $before || 0o100000 !== ($before['mode'] & 0o170000) || 1 !== $before['nlink']
            || realpath($path) !== $path) {
            throw DocumentationProvenanceException::unsafeInventory();
        }
        if ($before['size'] < 0 || $before['size'] > min(self::MAX_FILE_BYTES, $remaining)) {
            throw DocumentationProvenanceException::inventoryLimitExceeded();
        }

        return $before;
    }

    /** @param array<array-key, int> $before */
    private static function read(string $path, array $before, ?string $oid): string
    {
        $stream = @fopen($path, 'rb');
        if (false === $stream) {
            throw DocumentationProvenanceException::unsafeInventory();
        }

        try {
            $status = fstat($stream);
            if (false === $status || ! self::same($before, $status)) {
                throw DocumentationProvenanceException::unsafeInventory();
            }
            $digest = self::hashes($stream, $before['size'], $oid);
            $status = fstat($stream);
        } finally {
            fclose($stream);
        }
        clearstatcache(true);
        $after = @lstat($path);
        if (false === $status || false === $after || ! self::same($before, $status) || ! self::same($before, $after)
            || realpath($path) !== $path) {
            throw DocumentationProvenanceException::unsafeInventory();
        }

        return $digest;
    }

    /** @param resource $stream */
    private static function hashes($stream, int $size, ?string $oid): string
    {
        $git = null === $oid ? null : hash_init(40 === \strlen($oid) ? 'sha1' : 'sha256');
        $sha = hash_init('sha256');
        if ($git instanceof \HashContext) {
            hash_update($git, 'blob ' . $size . "\0");
        }
        foreach (self::chunks($stream, $size) as $chunk) {
            if ($git instanceof \HashContext) {
                hash_update($git, $chunk);
            }
            hash_update($sha, $chunk);
        }
        if ($git instanceof \HashContext && null !== $oid && ! hash_equals($oid, hash_final($git))) {
            throw DocumentationProvenanceException::candidateMismatch();
        }

        return hash_final($sha);
    }

    /**
     * @param resource $stream
     * @return Generator<int, string>
     */
    private static function chunks($stream, int $size): Generator
    {
        $read = 0;
        while (! feof($stream)) {
            $chunk = fread($stream, 65_536);
            if (false === $chunk || ('' === $chunk && ! feof($stream))) {
                throw DocumentationProvenanceException::unsafeInventory();
            }
            $read += \strlen($chunk);
            if ($read > $size) {
                throw DocumentationProvenanceException::unsafeInventory();
            }

            yield $chunk;
        }
        if ($read !== $size) {
            throw DocumentationProvenanceException::candidateMismatch();
        }
    }

    /**
     * @param array<array-key, int> $before
     * @param array<array-key, int> $after
     */
    private static function same(array $before, array $after): bool
    {
        return array_all(['dev', 'ino', 'mode', 'nlink', 'size', 'mtime', 'ctime'], static fn(string $field): bool => $before[$field] === $after[$field]);
    }
}
