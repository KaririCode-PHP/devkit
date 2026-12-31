<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/**
 * Names a kind of weakness of the CWE list, such as `CWE-89`. A value always holds such an identifier, so whoever
 * receives one does not check it again.
 *
 * @internal
 */
final readonly class CweId
{
    private const string LEADING = '/\ACWE-[1-9][0-9]{0,8}(?![0-9])/';

    private function __construct(public string $id) {}

    /** The weakness a text names; null when the text is no such identifier. */
    public static function tryFrom(string $text): ?self
    {
        $weakness = self::leading($text);

        return $weakness?->id === $text ? $weakness : null;
    }

    /** The weakness a text starts with, as `CWE-89: SQL injection` does; null when it starts with none. */
    public static function leading(string $text): ?self
    {
        return 1 === preg_match(self::LEADING, $text, $match) ? new self($match[0]) : null;
    }
}
