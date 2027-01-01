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

/** The same query where the method reads the answer in another way, or takes the password from elsewhere. */
final readonly class AnswerReader
{
    private const string RANGE_URL = 'https://api.pwnedpasswords.com/range/';

    public function __construct(private string $password) {}

    /** The digest is compared with the digits that were sent and a line of the answer. */
    public function comparesTheWholeDigest(string $password): bool
    {
        $hash = strtoupper(sha1($password)); // corpus: safe semgrep=none
        $prefix = substr($hash, 0, 5);
        foreach ((array) file(self::RANGE_URL . $prefix) as $line) {
            [$rest, $count] = explode(':', (string) $line);
            if ($prefix . $rest === $hash && (int) $count > 0) {
                return true;
            }
        }

        return false;
    }

    /** The variable takes the lines of the answer after the digest was cut. */
    public function readsTheAnswerIntoTheSameVariable(): bool
    {
        $hash = strtoupper(sha1($this->password)); // corpus: safe semgrep=none
        $rest = substr($hash, 5);
        foreach ((array) file(self::RANGE_URL . substr($hash, 0, 5)) as $line) {
            [$hash, $count] = explode(':', (string) $line);
            if ($hash === $rest && (int) $count > 0) {
                return true;
            }
        }

        return false;
    }

    public function clearsTheDigest(object $user): string
    {
        $hash = strtoupper(sha1((string) $user->password)); // corpus: safe semgrep=none
        $address = self::RANGE_URL . substr($hash, 0, 5);
        sodium_memzero($hash);

        return $address;
    }
}
