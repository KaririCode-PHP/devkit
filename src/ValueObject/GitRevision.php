<?php

declare(strict_types=1);

namespace KaririCode\Devkit\ValueObject;

use KaririCode\Devkit\Exception\InvalidDigestException;

/**
 * Names a commit of a Git repository, by the SHA-1 or the SHA-256 digest that the repository uses. A value always holds
 * a whole digest in lowercase hexadecimal digits, so whoever receives one does not check it again.
 *
 * @internal
 */
final readonly class GitRevision
{
    /** The whole text of a revision, for an option that takes one. */
    public const string PATTERN = '/\A(?:[0-9a-f]{40}|[0-9a-f]{64})\z/';

    /** The same for a repository that uses SHA-1, the only one that GitHub hosts. */
    public const string SHA1_PATTERN = '/\A[0-9a-f]{40}\z/';

    private function __construct(public string $digits) {}

    /** The revision a text writes; an exception when the text is not one. */
    public static function from(string $digits): self
    {
        return self::tryFrom($digits) ?? throw InvalidDigestException::notRevision();
    }

    /** The revision a text writes; null when the text is not one. */
    public static function tryFrom(string $digits): ?self
    {
        return 1 === preg_match(self::PATTERN, $digits) ? new self($digits) : null;
    }

    /** The revision a text writes in the digest of SHA-1; null when the text is not one. */
    public static function trySha1(string $digits): ?self
    {
        return 1 === preg_match(self::SHA1_PATTERN, $digits) ? new self($digits) : null;
    }

    public function equals(self $other): bool
    {
        return $this->digits === $other->digits;
    }
}
