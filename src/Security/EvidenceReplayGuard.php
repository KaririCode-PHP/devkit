<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use InvalidArgumentException;
use RuntimeException;

/** Single-consumption marker in an independently protected persistent directory. */
final readonly class EvidenceReplayGuard
{
    public function consume(string $root, string $runId): void
    {
        if ('Linux' !== PHP_OS_FAMILY || ! str_starts_with($root, '/') || realpath($root) !== $root || ! is_dir($root)
            || 1 !== preg_match('/\A[0-9a-f]{32}\z/', $runId)) {
            throw new InvalidArgumentException('Invalid replay guard input.');
        }
        $mode = @fileperms($root);
        if (false === $mode || 0o700 !== ($mode & 0o7777)) {
            throw new InvalidArgumentException('Replay store must be a private mode-0700 directory.');
        }
        // Existing marker, symlink, or any filesystem failure must deny consumption.
        $marker = @fopen($root . '/' . $runId, 'x');
        if (false === $marker) {
            throw new RuntimeException('Evidence run already consumed or replay store unavailable.');
        }
        fclose($marker);
    }
}
