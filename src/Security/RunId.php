<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/**
 * Tells one scan from every other scan of the same source, so that evidence of one never passes for evidence of
 * another. A value always holds 32 lowercase hexadecimal digits.
 *
 * @internal
 */
final readonly class RunId
{
    private const string PATTERN = '/\A[0-9a-f]{32}\z/';

    /** The random bytes that the digits write. */
    private const int BYTES = 16;

    private function __construct(public string $digits) {}

    public static function random(): self
    {
        return new self(bin2hex(random_bytes(self::BYTES)));
    }

    /** The id a text writes; null when the text is not one. */
    public static function tryFrom(string $digits): ?self
    {
        return 1 === preg_match(self::PATTERN, $digits) ? new self($digits) : null;
    }
}
