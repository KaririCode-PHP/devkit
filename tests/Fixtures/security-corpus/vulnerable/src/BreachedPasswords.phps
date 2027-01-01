<?php

declare(strict_types=1);

namespace Corpus;

use PDO;

/** Declares the address of the Pwned Passwords range API: only a range query may use SHA-1 here. */
final class BreachedPasswords
{
    private const string RANGE_URL = 'https://api.pwnedpasswords.com/range/';

    /** The whole digest leaves the method. */
    public function digest(string $password): string
    {
        return sha1($password); // corpus: vulnerable semgrep=kcode.php.weak-password-hash
    }

    /** The value that is cut is not the digest. */
    public function keepsTheDigest(string $password, string $label): string
    {
        $hash = strtoupper(sha1($password)); // corpus: vulnerable semgrep=kcode.php.weak-password-hash

        return self::RANGE_URL . substr($label, 0, 5) . $hash;
    }

    /** The statement that gives the digest to the variable stores it too. */
    public function storesTheArgument(string $password, PDO $pdo): string
    {
        $statement = $pdo->prepare('INSERT INTO accounts (hash) VALUES (?)');
        $statement->execute([$hash = strtoupper(sha1($password))]); // corpus: vulnerable semgrep=kcode.php.weak-password-hash

        return self::RANGE_URL . substr($hash, 0, 5);
    }

    /** The five digits are cut from the second digest; the first one is compared with a stored hash. */
    public function comparesTheOldPassword(string $oldPassword, string $password, string $stored): string
    {
        $hash = strtoupper(sha1($oldPassword)); // corpus: vulnerable semgrep=kcode.php.weak-password-hash
        if ($stored !== $hash) {
            return '';
        }
        $hash = strtoupper(sha1($password)); // corpus: safe semgrep=none

        return self::RANGE_URL . substr($hash, 0, 5);
    }

    /** The API does not know MD5. */
    public function md5Prefix(string $password): string
    {
        $hash = strtoupper(md5($password)); // corpus: vulnerable semgrep=kcode.php.weak-password-hash

        return self::RANGE_URL . substr($hash, 0, 5);
    }

    /** A range query that stores the digest too. */
    public function storesTheDigest(string $password, PDO $pdo): string
    {
        $hash = strtoupper(sha1($password)); // corpus: vulnerable semgrep=kcode.php.weak-password-hash
        $pdo->prepare('INSERT INTO accounts (hash) VALUES (?)')->execute([$hash]);

        return self::RANGE_URL . substr($hash, 0, 5);
    }
}

/** Range queries on a property: the same expression in another call is not one. */
final class RegisteredPassword
{
    private const string RANGE_URL = 'https://api.pwnedpasswords.com/range/';

    private string $kept = '';

    public function __construct(private readonly string $password) {}

    public function address(): string
    {
        $hash = strtoupper(sha1($this->password)); // corpus: safe semgrep=none

        return self::RANGE_URL . substr($hash, 0, 5);
    }

    /** Another method of the class that makes the query. */
    public function digest(): string
    {
        return sha1($this->password); // corpus: vulnerable semgrep=kcode.php.weak-password-hash
    }

    /** A second digest beside the query. */
    public function storesASecondDigest(PDO $pdo): string
    {
        $hash = strtoupper(sha1($this->password)); // corpus: safe semgrep=none
        $pdo->prepare('INSERT INTO accounts (hash) VALUES (?)')->execute([
            sha1($this->password), // corpus: vulnerable semgrep=kcode.php.weak-password-hash
        ]);

        return self::RANGE_URL . substr($hash, 0, 5);
    }

    /** The digest is kept on the object. */
    public function keepsTheDigest(): string
    {
        $this->kept = strtoupper(sha1($this->password)); // corpus: vulnerable semgrep=kcode.php.weak-password-hash

        return self::RANGE_URL . substr($this->kept, 0, 5);
    }

    /** The digest is kept on the object by the statement that gives it to the variable. */
    public function keepsTheDigestInOneStatement(): string
    {
        $this->kept = $hash = strtoupper(sha1($this->password)); // corpus: vulnerable semgrep=kcode.php.weak-password-hash

        return self::RANGE_URL . substr($hash, 0, 5);
    }
}

/** Range queries whose method also uses the digest for something else. */
final class DigestInUse
{
    private const string RANGE_URL = 'https://api.pwnedpasswords.com/range/';

    private string $kept = '';

    /** @return list<string> */
    public function returnsTheDigest(string $password): array
    {
        $hash = strtoupper(sha1($password)); // corpus: vulnerable semgrep=kcode.php.weak-password-hash

        return [self::RANGE_URL . substr($hash, 0, 5), $hash];
    }

    /** Only one branch keeps the digest. */
    public function keepsTheDigestInABranch(string $password, bool $remember): string
    {
        $hash = strtoupper(sha1($password)); // corpus: vulnerable semgrep=kcode.php.weak-password-hash
        if ($remember) {
            $this->kept = $hash;
        }

        return self::RANGE_URL . substr($hash, 0, 5);
    }

    /** The application stores such a digest: this one is compared with it. */
    public function comparesTheStoredHash(string $password, string $stored): string
    {
        $hash = strtoupper(sha1($password)); // corpus: vulnerable semgrep=kcode.php.weak-password-hash

        return hash_equals($stored, $hash) ? self::RANGE_URL . substr($hash, 0, 5) : '';
    }

    /** The digest is stored before the variable takes a line of the answer. */
    public function storesTheDigestBeforeTheAnswer(string $password, PDO $pdo): bool
    {
        $hash = strtoupper(sha1($password)); // corpus: vulnerable semgrep=kcode.php.weak-password-hash
        $rest = substr($hash, 5);
        $lines = (array) file(self::RANGE_URL . substr($hash, 0, 5));
        $pdo->prepare('INSERT INTO accounts (hash) VALUES (?)')->execute([$hash]);
        foreach ($lines as $line) {
            [$hash, $count] = explode(':', (string) $line);
            if ($hash === $rest && (int) $count > 0) {
                return true;
            }
        }

        return false;
    }

    /** The rest of the digest is stored: the rule does not follow what `substr()` returns. */
    public function storesTheRest(string $password, PDO $pdo): string
    {
        $hash = strtoupper(sha1($password)); // corpus: vulnerable semgrep=none
        $pdo->prepare('INSERT INTO accounts (hash) VALUES (?)')->execute([substr($hash, 5)]);

        return self::RANGE_URL . substr($hash, 0, 5);
    }

    /** The digest is stored after the block that holds the statement: the rule reads that block only. */
    public function storesTheDigestAfterTheBlock(string $password, PDO $pdo): string
    {
        $address = '';
        if ('' !== $password) {
            $hash = strtoupper(sha1($password)); // corpus: vulnerable semgrep=none
            $address = self::RANGE_URL . substr($hash, 0, 5);
        }
        $pdo->prepare('INSERT INTO accounts (hash) VALUES (?)')->execute([$hash ?? '']);

        return $address;
    }
}

/** The service knows no digest of a salted password: these are no range queries. */
final class SaltedPasswords
{
    private const string RANGE_URL = 'https://api.pwnedpasswords.com/range/';

    public function concatenated(string $password, string $salt): string
    {
        $hash = strtoupper(sha1($salt . $password)); // corpus: vulnerable semgrep=kcode.php.weak-password-hash

        return self::RANGE_URL . substr($hash, 0, 5);
    }

    public function interpolated(string $password, string $salt): string
    {
        $hash = strtoupper(sha1("{$salt}{$password}")); // corpus: vulnerable semgrep=kcode.php.weak-password-hash

        return self::RANGE_URL . substr($hash, 0, 5);
    }

    public function peppered(string $password, string $pepper): string
    {
        $hash = strtoupper(sha1(hash_hmac('sha512', $password, $pepper))); // corpus: vulnerable semgrep=kcode.php.weak-password-hash

        return self::RANGE_URL . substr($hash, 0, 5);
    }
}

/** The same code for another address. */
final class OtherService
{
    private const string RANGE_URL = 'https://passwords.example/range/';

    public function address(string $password): string
    {
        $hash = strtoupper(sha1($password)); // corpus: vulnerable semgrep=kcode.php.weak-password-hash

        return self::RANGE_URL . substr($hash, 0, 5);
    }
}

/** The same code without a declared address: naming https://api.pwnedpasswords.com/range/ here is not enough. */
final class UndeclaredService
{
    public function address(string $password): string
    {
        $hash = strtoupper(sha1($password)); // corpus: vulnerable semgrep=kcode.php.weak-password-hash

        return 'https://api.pwnedpasswords.com/range/' . substr($hash, 0, 5);
    }
}
