<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

use KaririCode\Devkit\ValueObject\GitRevision;

/**
 * Names the content of a file the way a Git tree does, by the SHA-1 or the SHA-256 digest of its bytes behind a header.
 * A value always holds a whole digest in lowercase hexadecimal digits.
 *
 * @internal
 */
final readonly class ObjectName
{
    private function __construct(public string $digits) {}

    /** The name Git gives the bytes of a file in a repository of this format. */
    public static function ofFile(string $bytes, ObjectFormat $format): self
    {
        return new self(hash($format->value, 'blob ' . \strlen($bytes) . "\0" . $bytes));
    }

    /** The name a text writes; null when the text is not one. */
    public static function tryFrom(string $digits): ?self
    {
        return 1 === preg_match(GitRevision::PATTERN, $digits) ? new self($digits) : null;
    }

    public function equals(self $other): bool
    {
        return $this->digits === $other->digits;
    }
}
