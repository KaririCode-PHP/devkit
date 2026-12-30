<?php

declare(strict_types=1);

namespace KaririCode\Devkit\ValueObject;

use KaririCode\Devkit\Exception\InvalidDigestException;

/**
 * Names some bytes by their SHA-256 digest, as the documents and the options of Devkit do. A value always holds 64
 * lowercase hexadecimal digits, so whoever receives one does not check it again.
 *
 * @internal
 */
final readonly class Sha256
{
    /** The whole text of a digest, for an option that takes one. */
    public const string PATTERN = '/\A[0-9a-f]{64}\z/';

    private function __construct(public string $digits) {}

    public static function of(string $bytes): self
    {
        return new self(hash('sha256', $bytes));
    }

    /** The digest of a file as it is now; null when it cannot be read. */
    public static function ofFile(string $path): ?self
    {
        $digits = @hash_file('sha256', $path);

        return false === $digits ? null : new self($digits);
    }

    /** The digest a text writes; an exception when the text is not one. */
    public static function from(string $digits): self
    {
        return self::tryFrom($digits) ?? throw InvalidDigestException::notSha256();
    }

    /** The digest a text writes; null when the text is not one. */
    public static function tryFrom(string $digits): ?self
    {
        return 1 === preg_match(self::PATTERN, $digits) ? new self($digits) : null;
    }

    public function equals(self $other): bool
    {
        return hash_equals($this->digits, $other->digits);
    }

    /** Whether the bytes are the ones this digest names. */
    public function matches(string $bytes): bool
    {
        return $this->equals(self::of($bytes));
    }
}
