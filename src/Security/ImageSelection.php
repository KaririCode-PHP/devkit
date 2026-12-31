<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use KaririCode\Devkit\ValueObject\Sha256;

/**
 * The one container image a scan was asked for, with the SHA-256 its evidence is bound to.
 * A registry reference is selected by digest, never by tag: a tag can name another image later.
 *
 * @internal
 */
final readonly class ImageSelection
{
    /** `[host[:port]/]path@sha256:<digest>`, in the lowercase alphabet of repository names. */
    private const string REFERENCE = '~\A(?:[a-z0-9]+(?:[._-]+[a-z0-9]+)*(?::[0-9]{1,5})?/)?[a-z0-9]+(?:[._-]+[a-z0-9]+)*(?:/[a-z0-9]+(?:[._-]+[a-z0-9]+)*)*@sha256:([0-9a-f]{64})\z~';

    private const int MAX_REFERENCE_BYTES = 512;

    /**
     * @param string $target Registry reference, or canonical path of the archive
     * @param Sha256 $sha256 Manifest digest named by the reference, or the digest of the archive file
     * @param array<string, int> $identity File identity of the archive when it was measured; empty for a reference
     */
    private function __construct(public string $target, public bool $archive, public Sha256 $sha256, private array $identity) {}

    /** Null when the value is not a repository name followed by a SHA-256 digest. */
    public static function reference(string $reference): ?self
    {
        if (\strlen($reference) > self::MAX_REFERENCE_BYTES || 1 !== preg_match(self::REFERENCE, $reference, $match)) {
            return null;
        }

        return new self($reference, false, Sha256::from($match[1]), []);
    }

    /** Null when the path is not the canonical path of a readable regular file. */
    public static function archive(string $path): ?self
    {
        clearstatcache(true);
        if (! str_starts_with($path, '/') || realpath($path) !== $path) {
            return null;
        }
        $identity = self::identity($path);
        $digest = null === $identity ? null : Sha256::ofFile($path);
        if (null === $identity || ! $digest instanceof Sha256 || self::identity($path) !== $identity) {
            return null;
        }

        return new self($path, true, $digest, $identity);
    }

    /** Whether the archive is still the file that was measured; a reference never changes. */
    public function unchanged(): bool
    {
        return ! $this->archive || (realpath($this->target) === $this->target && self::identity($this->target) === $this->identity);
    }

    /** @return array<string, int>|null Identity of a regular file; null for anything else */
    private static function identity(string $path): ?array
    {
        clearstatcache(true);
        $status = @lstat($path);
        if (false === $status || ! new FileMode($status['mode'])->isRegularFile()) {
            return null;
        }
        $identity = [];
        foreach (['dev', 'ino', 'mode', 'uid', 'gid', 'size', 'mtime', 'ctime'] as $field) {
            $identity[$field] = $status[$field];
        }

        return $identity;
    }
}
