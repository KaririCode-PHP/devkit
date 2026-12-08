<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use InvalidArgumentException;
use RuntimeException;

/** Measures a protected exported source tree, not a live or hostile checkout. */
final readonly class ProtectedSourceMeasurement
{
    private const int MAX_ENTRIES = 50_000;
    private const int MAX_FILE_BYTES = 16_777_216;
    private const int MAX_TOTAL_BYTES = 268_435_456;

    /** @phpstan-impure */
    public function measure(string $root): string
    {
        if ('Linux' !== PHP_OS_FAMILY || '/' === $root || ! str_starts_with($root, '/') || realpath($root) !== $root || ! is_dir($root)) {
            throw new InvalidArgumentException('A protected canonical source directory is required.');
        }
        $records = [];
        $bytes = 0;
        $this->walk($root, '', 0, $records, $bytes);
        ksort($records, SORT_STRING);

        return hash('sha256', "kcode-source-v1\n" . implode("\n", $records));
    }

    public function assertMatches(string $root, string $expectedDigest): void
    {
        if (! hash_equals($expectedDigest, $this->measure($root))) {
            throw new InvalidArgumentException('Source measurement does not match expected digest.');
        }
    }

    /** @param array<string, string> $records */
    private function walk(string $root, string $relative, int $depth, array &$records, int &$bytes): void
    {
        if ($depth > 32) {
            throw new RuntimeException('Source nesting limit exceeded.');
        }
        $directory = '' === $relative ? $root : $root . '/' . $relative;
        $handle = @opendir($directory);
        if (false === $handle) {
            throw new RuntimeException('Cannot read source directory.');
        }

        try {
            while (false !== ($name = readdir($handle))) {
                if ('.' === $name || '..' === $name) {
                    continue;
                }
                if ('.git' === $name || \count($records) >= self::MAX_ENTRIES) {
                    throw new RuntimeException('Source tree is not an admissible exported snapshot.');
                }
                $child = '' === $relative ? $name : $relative . '/' . $name;
                $path = $root . '/' . $child;
                clearstatcache(true, $path);
                $stat = @lstat($path);
                if (false === $stat) {
                    throw new RuntimeException('Source entry unavailable.');
                }
                $key = 'p' . bin2hex($child);
                $mode = $stat['mode'] & 0o177777;
                $type = $mode & 0o170000;
                if (0o040000 === $type) {
                    $records[$key] = $key . ':directory:' . $mode;
                    $this->walk($root, $child, $depth + 1, $records, $bytes);
                } elseif (0o100000 === $type) {
                    if ($stat['size'] > self::MAX_FILE_BYTES || $stat['size'] > self::MAX_TOTAL_BYTES - $bytes) {
                        throw new RuntimeException('Source byte budget exceeded.');
                    }
                    $content = @file_get_contents($path, false, null, 0, self::MAX_FILE_BYTES + 1);
                    clearstatcache(true, $path);
                    $after = @lstat($path);
                    if (false === $content || false === $after || ! self::sameIdentity($stat, $after) || \strlen($content) !== $stat['size']) {
                        throw new RuntimeException('Source file changed or could not be read.');
                    }
                    $bytes += \strlen($content);
                    $records[$key] = $key . ':file:' . $mode . ':' . hash('sha256', $content);
                } else {
                    throw new RuntimeException('Unsupported source entry type.');
                }
            }
        } finally {
            closedir($handle);
        }
    }

    /**
     * @param array<array-key, int> $before
     * @param array<array-key, int> $after
     */
    private static function sameIdentity(array $before, array $after): bool
    {
        foreach (['dev', 'ino', 'mode', 'size', 'mtime', 'ctime'] as $field) {
            if ($before[$field] !== $after[$field]) {
                return false;
            }
        }

        return true;
    }
}
