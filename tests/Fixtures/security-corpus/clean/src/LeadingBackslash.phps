<?php

declare(strict_types=1);

namespace Corpus;

use CurlHandle;
use PDO;

/** Safe uses of native functions and constants that carry a leading backslash: no marked line is reported. */
final class LeadingBackslash
{
    private const string RANGE_URL = 'https://api.pwnedpasswords.com/range/';

    public function tls(CurlHandle $handle): void
    {
        \curl_setopt($handle, \CURLOPT_SSL_VERIFYPEER, true); // corpus: safe semgrep=none
        \curl_setopt($handle, \CURLOPT_SSL_VERIFYHOST, 2); // corpus: safe semgrep=none
        \curl_setopt($handle, \CURLOPT_HEADER, false); // corpus: safe semgrep=none
        \curl_setopt_array($handle, [\CURLOPT_HEADER => false, \CURLOPT_SSL_VERIFYPEER => true]); // corpus: safe semgrep=none
    }

    public function deserialize(string $payload): mixed
    {
        return \unserialize($payload, ['allowed_classes' => false]); // corpus: safe semgrep=none
    }

    public function deserializeLiteral(): mixed
    {
        return \unserialize('a:0:{}'); // corpus: safe semgrep=none
    }

    public function passwordHash(string $password): string
    {
        return \password_hash($password, \PASSWORD_DEFAULT); // corpus: safe semgrep=none
    }

    /** A function of a library with the name of a native one. */
    public function functionOfALibrary(string $password): string
    {
        return \Vendor\Digest\md5($password); // corpus: safe semgrep=none
    }

    public function digest(string $fileContents): string
    {
        return \hash('sha256', $fileContents); // corpus: safe semgrep=none
    }

    public function token(): string
    {
        return \bin2hex(\random_bytes(16)); // corpus: safe semgrep=none
    }

    public function cipher(string $data, string $key, string $iv): string
    {
        return (string) \openssl_encrypt($data, 'aes-256-gcm', $key, 0, $iv); // corpus: safe semgrep=none
    }

    public function xml(string $xml): void
    {
        \simplexml_load_string($xml, 'SimpleXMLElement', \LIBXML_NONET); // corpus: safe semgrep=none
    }

    public function sql(PDO $pdo, string $id): void
    {
        $pdo->query('SELECT * FROM users WHERE id = ' . \intval($id)); // corpus: safe semgrep=none
    }

    public function isBreached(string $password): bool
    {
        $hash = \strtoupper(\sha1($password)); // corpus: safe semgrep=none
        $range = (string) \file_get_contents(self::RANGE_URL . \substr($hash, 0, 5));

        return \str_contains($range, \substr($hash, 5) . ':');
    }
}
