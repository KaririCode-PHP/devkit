<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/**
 * Verifies a caller-trusted digest on a protected, canonical Linux path.
 *
 * @internal
 */
final readonly class ExecutableVerifier
{
    public function verify(string $path, string $sha256): ExecutableAdmission
    {
        if ('Linux' !== PHP_OS_FAMILY || ! str_starts_with($path, '/') || str_contains($path, "\0") || 1 !== preg_match('/\A[0-9a-f]{64}\z/', $sha256)) {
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
        if (0o100000 !== ($before['mode'] & 0o170000) || ! is_executable($path) || 0 !== ($before['mode'] & 0o6022)) {
            return ExecutableAdmission::UnsafeMode;
        }
        if ($before['size'] < 1 || $before['size'] > 536_870_912) {
            return ExecutableAdmission::UnsafeMode;
        }

        return $before;
    }

    /**
     * Hashes the inspected file, and admits it when it is still that file and has the pinned digest.
     * @param array<array-key, int> $before Status of the file when it was inspected
     */
    private function measure(string $path, string $sha256, array $before): ExecutableAdmission
    {
        $digest = @hash_file('sha256', $path);
        clearstatcache(true);
        $after = @lstat($path);
        if (false === $after || realpath($path) !== $path || ! $this->sameIdentity($before, $after)) {
            return ExecutableAdmission::Changed;
        }
        if (false === $digest) {
            return ExecutableAdmission::Unreadable;
        }

        return hash_equals($sha256, $digest) ? ExecutableAdmission::Verified : ExecutableAdmission::DigestMismatch;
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
