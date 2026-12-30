<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use KaririCode\Devkit\ValueObject\GitRevision;
use KaririCode\Devkit\ValueObject\Sha256;

/**
 * What a scan covered: the revision of the project, the SHA-256 of what was scanned (its source tree, an image
 * or the origin of an application), and whether the working tree had uncommitted changes.
 *
 * @internal
 */
final readonly class ScannedSource
{
    /** What the caller of a command declares about the working tree. */
    public const string STATE = '/\A(?:clean|dirty)\z/';

    private const string DIRTY = 'dirty';

    public function __construct(
        public GitRevision $revision,
        public Sha256 $sha256,
        public bool $dirty,
    ) {}

    /** @param string $state Either word of {@see STATE} */
    public static function declared(GitRevision $revision, Sha256 $sha256, string $state): self
    {
        return new self($revision, $sha256, self::DIRTY === $state);
    }

    /** Whether both are the same revision, digest and state of the working tree. */
    public function equals(self $other): bool
    {
        return $this->revision->equals($other->revision) && $this->sha256->equals($other->sha256) && $this->dirty === $other->dirty;
    }
}
