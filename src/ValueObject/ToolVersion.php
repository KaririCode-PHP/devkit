<?php

declare(strict_types=1);

namespace KaririCode\Devkit\ValueObject;

/**
 * Names the version of a tool as the lock of a toolchain, the configuration of an owner or a scanner writes it: up to 64
 * characters, the first a letter or a digit. A value always has that form, so whoever receives one does not check it
 * again.
 *
 * @internal
 */
final readonly class ToolVersion
{
    private const string PATTERN = '/\A[A-Za-z0-9][A-Za-z0-9.+_-]{0,63}\z/';

    private function __construct(public string $text) {}

    /** The version a text names; null when the text has another form. */
    public static function tryFrom(string $text): ?self
    {
        return 1 === preg_match(self::PATTERN, $text) ? new self($text) : null;
    }

    public function equals(self $other): bool
    {
        return $this->text === $other->text;
    }
}
