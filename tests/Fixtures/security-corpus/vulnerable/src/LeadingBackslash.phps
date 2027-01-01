<?php

declare(strict_types=1);

namespace Corpus;

use CurlHandle;
use DOMDocument;
use mysqli;
use PDO;

/** Insecure API use where the native function, its constant or both carry a leading backslash. */
final class LeadingBackslash
{
    private const string RANGE_URL = 'https://api.pwnedpasswords.com/range/';

    public function tls(CurlHandle $handle): void
    {
        \curl_setopt($handle, \CURLOPT_SSL_VERIFYPEER, false); // corpus: vulnerable semgrep=kcode.php.tls-verification-disabled
        \curl_setopt($handle, CURLOPT_SSL_VERIFYHOST, 0); // corpus: vulnerable semgrep=kcode.php.tls-verification-disabled
        curl_setopt($handle, \CURLOPT_SSL_VERIFYHOST, false); // corpus: vulnerable semgrep=kcode.php.tls-verification-disabled
        \curl_setopt_array($handle, [\CURLOPT_RETURNTRANSFER => true, \CURLOPT_SSL_VERIFYPEER => false]); // corpus: vulnerable semgrep=kcode.php.tls-verification-disabled
        $options = [\CURLOPT_RETURNTRANSFER => true];
        $options[\CURLOPT_SSL_VERIFYPEER] = false; // corpus: vulnerable semgrep=kcode.php.tls-verification-disabled
        \curl_setopt_array($handle, $options);
    }

    public function deserialize(string $payload): mixed
    {
        return \unserialize($payload); // corpus: vulnerable semgrep=kcode.php.unserialize-without-allowed-classes
    }

    public function deserializeAnyClass(string $payload): mixed
    {
        return \unserialize($payload, ['allowed_classes' => true]); // corpus: vulnerable semgrep=kcode.php.unserialize-without-allowed-classes
    }

    public function passwordMd5(string $password): string
    {
        return \md5($password); // corpus: vulnerable semgrep=kcode.php.weak-password-hash
    }

    /** Function names have no case in PHP. */
    public function passwordUpperCase(string $password): string
    {
        return \MD5($password); // corpus: vulnerable semgrep=kcode.php.weak-password-hash
    }

    public function passwordSha256(string $password): string
    {
        return \hash('sha256', $password); // corpus: vulnerable semgrep=kcode.php.weak-password-hash
    }

    public function passwordSalted(string $password, string $salt): string
    {
        return \sha1($salt . $password); // corpus: vulnerable semgrep=kcode.php.weak-password-hash
    }

    public function tokenUniqid(): string
    {
        return \md5(\uniqid()); // corpus: vulnerable semgrep=kcode.php.predictable-token
    }

    public function tokenTime(): string
    {
        return md5((string) \time()); // corpus: vulnerable semgrep=kcode.php.predictable-token
    }

    public function tokenMicrotime(): string
    {
        return \sha1(microtime()); // corpus: vulnerable semgrep=kcode.php.predictable-token
    }

    public function ecb(string $data, string $key): string
    {
        return (string) \openssl_encrypt($data, 'aes-128-ecb', $key); // corpus: vulnerable semgrep=kcode.php.ecb-cipher-mode
    }

    public function xml(string $xml): void
    {
        \simplexml_load_string($xml, 'SimpleXMLElement', \LIBXML_NOENT); // corpus: vulnerable semgrep=kcode.php.xml-external-entities-enabled
        $document = new DOMDocument();
        $document->loadXML($xml, \LIBXML_NOENT | \LIBXML_DTDLOAD); // corpus: vulnerable semgrep=kcode.php.xml-external-entities-enabled
        \libxml_disable_entity_loader(false); // corpus: vulnerable semgrep=kcode.php.xml-external-entities-enabled
    }

    public function sql(mysqli $link, string $name): void
    {
        \mysqli_query($link, 'SELECT 1 FROM t WHERE c = ' . $name); // corpus: vulnerable semgrep=kcode.php.sql-built-by-concatenation
    }

    /** A Pwned Passwords range query that stores the digest too. */
    public function storesTheDigest(string $password, PDO $pdo): string
    {
        $hash = \strtoupper(\sha1($password)); // corpus: vulnerable semgrep=kcode.php.weak-password-hash
        $pdo->prepare('INSERT INTO accounts (hash) VALUES (?)')->execute([$hash]);

        return self::RANGE_URL . \substr($hash, 0, 5);
    }

    /** The service knows no digest of a salted password. */
    public function asksForASaltedPassword(string $password, string $salt): string
    {
        $hash = \strtoupper(\sha1($salt . $password)); // corpus: vulnerable semgrep=kcode.php.weak-password-hash

        return self::RANGE_URL . \substr($hash, 0, 5);
    }
}
