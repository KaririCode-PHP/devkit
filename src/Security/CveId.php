<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/**
 * Names a vulnerability of the CVE list, such as `CVE-2026-55092`. A value always holds such an identifier, so whoever
 * receives one does not check it again.
 *
 * @internal
 */
final readonly class CveId
{
    private const string PATTERN = '/\ACVE-[0-9]{4}-[0-9]{4,16}\z/';

    private function __construct(public string $id) {}

    /** The vulnerability a text names; null when the text is no such identifier. */
    public static function tryFrom(string $text): ?self
    {
        return 1 === preg_match(self::PATTERN, $text) ? new self($text) : null;
    }
}
