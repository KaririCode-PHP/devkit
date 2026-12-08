<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use InvalidArgumentException;
use RuntimeException;

/** Verifies raw commit identity and the Git tree of a protected export; never invokes Git. */
final readonly class GitSnapshotVerifier
{
    private const int MAX_ENTRIES = 50_000;
    private const int MAX_FILE_BYTES = 16_777_216;
    private const int MAX_TOTAL_BYTES = 268_435_456;

    public function assertMatches(string $root, string $revision, string $commitBytes): void
    {
        if ('Linux' !== PHP_OS_FAMILY || '/' === $root || ! str_starts_with($root, '/') || realpath($root) !== $root || ! is_dir($root)
            || 1 !== preg_match('/\A(?:[0-9a-f]{40}|[0-9a-f]{64})\z/', $revision)
            || '' === $commitBytes || \strlen($commitBytes) > 1_048_576) {
            throw new InvalidArgumentException('Invalid Git snapshot verification input.');
        }
        $algorithm = 40 === \strlen($revision) ? 'sha1' : 'sha256';
        if (! hash_equals($revision, self::objectHash($algorithm, 'commit', $commitBytes))) {
            throw new InvalidArgumentException('Git commit object does not match expected revision.');
        }
        $headerEnd = strpos($commitBytes, "\n\n");
        $first = explode("\n", $commitBytes, 2)[0];
        if (false === $headerEnd || 1 !== preg_match('/\Atree ([0-9a-f]+)\z/', $first, $match) || \strlen($match[1]) !== \strlen($revision)) {
            throw new InvalidArgumentException('Invalid Git commit tree header.');
        }
        $entries = 0;
        $bytes = 0;
        $actual = $this->tree($root, $algorithm, 0, $entries, $bytes);
        if (! hash_equals($match[1], $actual)) {
            throw new InvalidArgumentException('Exported source does not match Git commit tree.');
        }
    }

    private function tree(string $directory, string $algorithm, int $depth, int &$entries, int &$bytes): string
    {
        if ($depth > 32) {
            throw new RuntimeException('Git snapshot nesting limit exceeded.');
        }
        $handle = @opendir($directory);
        if (false === $handle) {
            throw new RuntimeException('Cannot read Git snapshot directory.');
        }
        $records = [];

        try {
            while (false !== ($name = readdir($handle))) {
                if ('.' === $name || '..' === $name) {
                    continue;
                }
                if ('.git' === strtolower($name) || ++$entries > self::MAX_ENTRIES) {
                    throw new RuntimeException('Unsupported Git snapshot entry.');
                }
                $path = $directory . '/' . $name;
                clearstatcache(true, $path);
                $stat = @lstat($path);
                if (false === $stat) {
                    throw new RuntimeException('Git snapshot entry unavailable.');
                }
                $type = $stat['mode'] & 0o170000;
                if (0o040000 === $type) {
                    $mode = '40000';
                    $sort = $name . '/';
                    $digest = $this->tree($path, $algorithm, $depth + 1, $entries, $bytes);
                } elseif (0o100000 === $type) {
                    $mode = 0 !== ($stat['mode'] & 0o100) ? '100755' : '100644';
                    $sort = $name;
                    $digest = $this->blob($path, $algorithm, $stat, $bytes);
                } else {
                    throw new RuntimeException('Git snapshot supports only regular files and directories.');
                }
                $binary = hex2bin($digest);
                if (false === $binary) {
                    throw new RuntimeException('Invalid Git object digest.');
                }
                $records['p' . bin2hex($sort)] = $mode . ' ' . $name . "\0" . $binary;
            }
        } finally {
            closedir($handle);
        }
        ksort($records, SORT_STRING);

        return self::objectHash($algorithm, 'tree', implode('', $records));
    }

    /** @param array<array-key, int> $stat */
    private function blob(string $path, string $algorithm, array $stat, int &$bytes): string
    {
        if ($stat['size'] > self::MAX_FILE_BYTES || $stat['size'] > self::MAX_TOTAL_BYTES - $bytes || 0 !== ($stat['mode'] & 0o7000)) {
            throw new RuntimeException('Git snapshot file exceeds bounds or has unsafe mode.');
        }
        $content = @file_get_contents($path, false, null, 0, self::MAX_FILE_BYTES + 1);
        clearstatcache(true, $path);
        $after = @lstat($path);
        if (false === $content || false === $after || \strlen($content) !== $stat['size']) {
            throw new RuntimeException('Git snapshot file changed or could not be read.');
        }
        foreach (['dev', 'ino', 'mode', 'size', 'mtime', 'ctime'] as $field) {
            if ($stat[$field] !== $after[$field]) {
                throw new RuntimeException('Git snapshot file changed during read.');
            }
        }
        $bytes += \strlen($content);

        return self::objectHash($algorithm, 'blob', $content);
    }

    private static function objectHash(string $algorithm, string $type, string $content): string
    {
        return hash($algorithm, $type . ' ' . \strlen($content) . "\0" . $content);
    }
}
