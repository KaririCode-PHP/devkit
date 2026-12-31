<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use KaririCode\Devkit\ValueObject\Sha256;

/**
 * Decides whether an executable is the one the caller trusts: a file only its owner may write, at a canonical path of a
 * Linux host, with the SHA-256 the caller gives.
 *
 * @internal
 */
final readonly class ExecutableVerifier
{
    private const int MAX_BYTES = 536_870_912;

    public function verify(string $path, Sha256 $sha256): ExecutableAdmission
    {
        if ('Linux' !== PHP_OS_FAMILY || ! str_starts_with($path, '/') || str_contains($path, "\0")) {
            return ExecutableAdmission::InvalidPin;
        }

        clearstatcache(true);
        $before = $this->inspect($path);

        return $before instanceof ExecutableAdmission ? $before : $this->measure($path, $sha256, $before);
    }

    /**
     * The status of the file when it is canonical, regular, executable, of 1 byte to 512 MiB, without the setuid
     * or setgid bit and not writable by group or others; the reason it is refused otherwise.
     * @return array<array-key, int>|ExecutableAdmission
     */
    private function inspect(string $path): array|ExecutableAdmission
    {
        $resolved = realpath($path);
        if (false === $resolved) {
            return ExecutableAdmission::Missing;
        }
        if ($resolved !== $path) {
            return ExecutableAdmission::UnsafePath;
        }

        $before = @lstat($path);
        if (false === $before) {
            return ExecutableAdmission::Missing;
        }
        $mode = new FileMode($before['mode']);
        if (! $mode->isRegularFile() || ! is_executable($path) || $mode->isShared() || $mode->changesIdentity()) {
            return ExecutableAdmission::UnsafeMode;
        }
        if ($before['size'] < 1 || $before['size'] > self::MAX_BYTES) {
            return ExecutableAdmission::UnsafeMode;
        }

        return $before;
    }

    /**
     * Hashes the inspected file, and admits it when it is still that file and has the pinned digest.
     * @param array<array-key, int> $before Status of the file when it was inspected
     */
    private function measure(string $path, Sha256 $sha256, array $before): ExecutableAdmission
    {
        $digest = Sha256::ofFile($path);
        clearstatcache(true);
        $after = @lstat($path);
        if (false === $after || realpath($path) !== $path || ! $this->sameIdentity($before, $after)) {
            return ExecutableAdmission::Changed;
        }
        if (! $digest instanceof Sha256) {
            return ExecutableAdmission::Unreadable;
        }

        return $sha256->equals($digest) ? ExecutableAdmission::Verified : ExecutableAdmission::DigestMismatch;
    }

    /**
     * @param array<array-key, int> $before
     * @param array<array-key, int> $after
     */
    private function sameIdentity(array $before, array $after): bool
    {
        return array_all(['dev', 'ino', 'mode', 'uid', 'gid', 'size', 'mtime', 'ctime'], fn(string $field): bool => $before[$field] === $after[$field]);
    }
}
