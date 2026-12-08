<?php

declare(strict_types=1);

namespace Corpus;

use CurlHandle;
use DOMDocument;
use PDO;

/** Safe counterparts of the insecure API uses: no marked line is reported. */
final class Sound
{
    private const string TABLE = 'users';

    public function tls(string $url, CurlHandle $handle): string
    {
        curl_setopt($handle, CURLOPT_SSL_VERIFYPEER, true); // corpus: safe semgrep=none
        curl_setopt($handle, CURLOPT_SSL_VERIFYHOST, 2); // corpus: safe semgrep=none
        curl_setopt_array($handle, [CURLOPT_RETURNTRANSFER => true, CURLOPT_SSL_VERIFYPEER => true]); // corpus: safe semgrep=none
        $options = [CURLOPT_RETURNTRANSFER => true];
        $options[CURLOPT_SSL_VERIFYPEER] = true; // corpus: safe semgrep=none
        curl_setopt_array($handle, $options);
        $context = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]); // corpus: safe semgrep=none

        return (string) curl_exec($handle) . (string) file_get_contents($url, false, $context);
    }

    public function deserialize(string $payload): mixed
    {
        return unserialize($payload, ['allowed_classes' => false]); // corpus: safe semgrep=none
    }

    public function deserializeKnownClass(string $payload): mixed
    {
        return unserialize($payload, ['allowed_classes' => [self::class]]); // corpus: safe semgrep=none
    }

    public function deserializeLiteral(): mixed
    {
        return unserialize('a:0:{}'); // corpus: safe semgrep=none
    }

    public function decode(string $payload): mixed
    {
        return json_decode($payload, true); // corpus: safe semgrep=none
    }

    public function evaluateLiteral(): mixed
    {
        return eval('return 1;'); // corpus: safe semgrep=none
    }

    public function passwordHash(string $password): string
    {
        return password_hash($password, PASSWORD_DEFAULT); // corpus: safe semgrep=none
    }

    public function checksum(string $fileContents): string
    {
        return md5($fileContents); // corpus: safe semgrep=none
    }

    public function digest(string $fileContents): string
    {
        return hash('sha256', $fileContents); // corpus: safe semgrep=none
    }

    public function cacheKey(string $query): string
    {
        return md5($query); // corpus: safe semgrep=none
    }

    public function token(): string
    {
        return bin2hex(random_bytes(16)); // corpus: safe semgrep=none
    }

    public function oneTimeCode(): int
    {
        return random_int(100000, 999999); // corpus: safe semgrep=none
    }

    public function cipher(string $data, string $key, string $iv): string
    {
        return (string) openssl_encrypt($data, 'aes-256-gcm', $key, 0, $iv); // corpus: safe semgrep=none
    }

    public function xml(string $xml): void
    {
        simplexml_load_string($xml); // corpus: safe semgrep=none
        simplexml_load_string($xml, 'SimpleXMLElement', LIBXML_NONET); // corpus: safe semgrep=none
        $document = new DOMDocument();
        $document->loadXML($xml); // corpus: safe semgrep=none
        $document->loadXML($xml, LIBXML_NONET); // corpus: safe semgrep=none
    }

    public function sql(PDO $pdo, string $name): void
    {
        $statement = $pdo->prepare('SELECT * FROM users WHERE name = :name'); // corpus: safe semgrep=none
        $statement->execute(['name' => $name]);
        $pdo->query('SELECT * FROM users ' . 'ORDER BY name'); // corpus: safe semgrep=none
        $pdo->query('SELECT * FROM ' . self::TABLE . ' LIMIT 10'); // corpus: safe semgrep=none
        $pdo->query('SELECT * FROM users WHERE id = ' . intval($name)); // corpus: safe semgrep=none
    }
}
