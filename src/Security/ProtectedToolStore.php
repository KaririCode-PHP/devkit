<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use InvalidArgumentException;
use RuntimeException;

/** Explicit offline installation of one owner-approved executable, no archives or network. */
final readonly class ProtectedToolStore
{
    private const int MAX_BYTES = 67_108_864;

    public function install(string $root, string $source, string $expectedDigest): string
    {
        if ('Linux' !== PHP_OS_FAMILY || ! str_starts_with($root, '/') || realpath($root) !== $root || ! is_dir($root)
            || ! str_starts_with($source, '/') || realpath($source) !== $source || ! is_file($source)
            || 1 !== preg_match('/\A[0-9a-f]{64}\z/', $expectedDigest)) {
            throw new InvalidArgumentException('Invalid protected tool installation input.');
        }
        $mode = @fileperms($root);
        if (false === $mode || 0o700 !== ($mode & 0o7777)) {
            throw new InvalidArgumentException('Tool store must be a private mode-0700 directory.');
        }
        $bytes = @file_get_contents($source, false, null, 0, self::MAX_BYTES + 1);
        if (false === $bytes || '' === $bytes || \strlen($bytes) > self::MAX_BYTES || ! hash_equals($expectedDigest, hash('sha256', $bytes))) {
            throw new InvalidArgumentException('Tool artifact integrity or size check failed.');
        }
        $destination = $root . '/' . $expectedDigest;
        $stage = $root . '/.stage-' . bin2hex(random_bytes(16));
        $handle = @fopen($stage, 'x+b');
        if (false === $handle) {
            throw new RuntimeException('Cannot create private staging file.');
        }

        try {
            if (! chmod($stage, 0o600) || fwrite($handle, $bytes) !== \strlen($bytes) || ! fflush($handle) || ! chmod($stage, 0o500)) {
                throw new RuntimeException('Cannot stage approved tool artifact.');
            }
            $verifier = new ExecutableVerifier();
            if (ExecutableAdmission::Verified !== $verifier->verify($stage, $expectedDigest)) {
                throw new RuntimeException('Staged tool verification failed.');
            }
            // Atomic no-overwrite publication on the same filesystem.
            if (! @link($stage, $destination) && ExecutableAdmission::Verified !== $verifier->verify($destination, $expectedDigest)) {
                throw new RuntimeException('Tool publication failed or destination is unsafe.');
            }
        } finally {
            fclose($handle);
            unlink($stage);
        }
        if (ExecutableAdmission::Verified !== new ExecutableVerifier()->verify($destination, $expectedDigest)) {
            throw new RuntimeException('Published tool verification failed.');
        }

        return $destination;
    }
}
