<?php

declare(strict_types=1);

namespace Corpus;

/** Asks the Pwned Passwords range API: five digits of the SHA-1 leave the process and nothing is stored. */
final readonly class BreachedPasswords
{
    private const string RANGE_URL = 'https://api.pwnedpasswords.com/range/';

    public function isBreached(string $password): bool
    {
        $hash = strtoupper(sha1($password)); // corpus: safe semgrep=none
        $range = (string) file_get_contents(self::RANGE_URL . substr($hash, 0, 5));

        return str_contains($range, substr($hash, 5) . ':');
    }
}

/** The same query with a constant that declares no type. */
final readonly class UntypedAddress
{
    private const RANGE_URL = 'https://api.pwnedpasswords.com/range/';

    public function address(string $password): string
    {
        $hash = strtoupper(sha1($password)); // corpus: safe semgrep=none

        return self::RANGE_URL . substr($hash, 0, 5);
    }
}
