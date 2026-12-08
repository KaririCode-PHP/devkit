<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/** Verifies a caller-trusted digest on a protected, canonical Linux path. */
final readonly class ExecutableVerifier
{
    public function verify(string $path, string $sha256): ExecutableAdmission
    {
        if ('Linux' !== PHP_OS_FAMILY || ! str_starts_with($path, '/') || str_contains($path, "\0") || 1 !== preg_match('/\A[0-9a-f]{64}\z/', $sha256)) {
            return ExecutableAdmission::InvalidPin;
        }

        clearstatcache(true);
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
        foreach (['dev', 'ino', 'mode', 'uid', 'gid', 'size', 'mtime', 'ctime'] as $field) {
            if ($before[$field] !== $after[$field]) {
                return false;
            }
        }

        return true;
    }
}
