<?php

declare(strict_types=1);

namespace Corpus;

use CurlHandle;
use DOMDocument;
use mysqli;
use PDO;

/** Insecure API use: every marked line is vulnerable; `semgrep=none` marks a form the rules do not match. */
final class Patterns
{
    private const string CIPHER = 'aes-256-ecb';

    private bool $verifyTls = false;

    public function tlsOption(string $url): string
    {
        $handle = curl_init($url);
        curl_setopt($handle, CURLOPT_SSL_VERIFYPEER, false); // corpus: vulnerable semgrep=kcode.php.tls-verification-disabled
        curl_setopt($handle, CURLOPT_SSL_VERIFYHOST, 0); // corpus: vulnerable semgrep=kcode.php.tls-verification-disabled

        return (string) curl_exec($handle);
    }

    public function tlsArray(CurlHandle $handle): void
    {
        curl_setopt_array($handle, [CURLOPT_RETURNTRANSFER => true, CURLOPT_SSL_VERIFYPEER => false]); // corpus: vulnerable semgrep=kcode.php.tls-verification-disabled
    }

    public function tlsStream(string $url): string
    {
        $context = stream_context_create(['ssl' => ['verify_peer' => false, 'verify_peer_name' => false]]); // corpus: vulnerable semgrep=kcode.php.tls-verification-disabled

        return (string) file_get_contents($url, false, $context);
    }

    public function tlsVariable(CurlHandle $handle): void
    {
        $verify = false;
        curl_setopt($handle, CURLOPT_SSL_VERIFYPEER, $verify); // corpus: vulnerable semgrep=kcode.php.tls-verification-disabled
    }

    public function tlsAssignedKey(CurlHandle $handle): void
    {
        $options = [CURLOPT_RETURNTRANSFER => true];
        $options[CURLOPT_SSL_VERIFYPEER] = false; // corpus: vulnerable semgrep=kcode.php.tls-verification-disabled
        curl_setopt_array($handle, $options);
    }

    /** The value comes from a property: the rule sees no literal. */
    public function tlsFromProperty(CurlHandle $handle): void
    {
        curl_setopt($handle, CURLOPT_SSL_VERIFYPEER, $this->verifyTls); // corpus: vulnerable semgrep=none
    }

    public function deserialize(string $payload): mixed
    {
        return unserialize($payload); // corpus: vulnerable semgrep=kcode.php.unserialize-without-allowed-classes
    }

    public function deserializeAnyClass(string $payload): mixed
    {
        return unserialize($payload, ['allowed_classes' => true]); // corpus: vulnerable semgrep=kcode.php.unserialize-without-allowed-classes
    }

    public function evaluate(string $code): mixed
    {
        return eval($code); // corpus: vulnerable semgrep=kcode.php.eval-of-dynamic-code
    }

    public function evaluateExpression(string $expression): mixed
    {
        return eval('return ' . $expression . ';'); // corpus: vulnerable semgrep=kcode.php.eval-of-dynamic-code
    }

    public function passwordMd5(string $password): string
    {
        return md5($password); // corpus: vulnerable semgrep=kcode.php.weak-password-hash
    }

    public function passwordProperty(object $user): string
    {
        return sha1((string) $user->password); // corpus: vulnerable semgrep=kcode.php.weak-password-hash
    }

    public function passwordSha256(string $password): string
    {
        return hash('sha256', $password); // corpus: vulnerable semgrep=kcode.php.weak-password-hash
    }

    public function passwordSalted(string $password, string $salt): string
    {
        return md5($salt . $password); // corpus: vulnerable semgrep=kcode.php.weak-password-hash
    }

    /** A credential whose name does not say "password". */
    public function pinDigest(string $pin): string
    {
        return md5($pin); // corpus: vulnerable semgrep=none
    }

    public function tokenUniqid(): string
    {
        return md5(uniqid()); // corpus: vulnerable semgrep=kcode.php.predictable-token
    }

    public function tokenRandom(): string
    {
        return sha1((string) mt_rand()); // corpus: vulnerable semgrep=kcode.php.predictable-token
    }

    public function tokenTime(): string
    {
        return md5((string) time()); // corpus: vulnerable semgrep=kcode.php.predictable-token
    }

    public function tokenMicrotime(): string
    {
        return sha1(microtime()); // corpus: vulnerable semgrep=kcode.php.predictable-token
    }

    /** A predictable number used as a one-time code, without a digest around it. */
    public function oneTimeCode(): string
    {
        return (string) rand(100000, 999999); // corpus: vulnerable semgrep=none
    }

    public function ecb(string $data, string $key): string
    {
        return (string) openssl_encrypt($data, 'aes-128-ecb', $key); // corpus: vulnerable semgrep=kcode.php.ecb-cipher-mode
    }

    public function ecbConstant(string $data, string $key): string
    {
        return (string) openssl_encrypt($data, self::CIPHER, $key); // corpus: vulnerable semgrep=kcode.php.ecb-cipher-mode
    }

    public function ecbVariable(string $data, string $key): string
    {
        $cipher = 'AES-128-ECB';

        return (string) openssl_decrypt($data, $cipher, $key); // corpus: vulnerable semgrep=kcode.php.ecb-cipher-mode
    }

    public function xml(string $xml): void
    {
        simplexml_load_string($xml, 'SimpleXMLElement', LIBXML_NOENT); // corpus: vulnerable semgrep=kcode.php.xml-external-entities-enabled
        $document = new DOMDocument();
        $document->loadXML($xml, LIBXML_NOENT | LIBXML_DTDLOAD); // corpus: vulnerable semgrep=kcode.php.xml-external-entities-enabled
        libxml_disable_entity_loader(false); // corpus: vulnerable semgrep=kcode.php.xml-external-entities-enabled
    }

    /** The options reach the parser through a variable. */
    public function xmlOptionsVariable(string $xml): void
    {
        $options = LIBXML_NOENT;
        new DOMDocument()->loadXML($xml, $options); // corpus: vulnerable semgrep=none
    }

    public function sql(PDO $pdo, mysqli $link, string $name): void
    {
        $pdo->query("SELECT * FROM users WHERE name = '" . $name . "'"); // corpus: vulnerable semgrep=kcode.php.sql-built-by-concatenation
        mysqli_query($link, 'SELECT 1 FROM t WHERE c = ' . $name); // corpus: vulnerable semgrep=kcode.php.sql-built-by-concatenation
        $pdo->query("SELECT * FROM users WHERE name = '{$name}'"); // corpus: vulnerable semgrep=kcode.php.sql-built-by-concatenation
        $statement = 'UPDATE users SET active = 0 WHERE name = ' . $name;
        $pdo->exec($statement); // corpus: vulnerable semgrep=kcode.php.sql-built-by-concatenation
    }

    /** The statement is built by sprintf(). */
    public function sqlFormatted(PDO $pdo, string $name): void
    {
        $pdo->query(sprintf("SELECT * FROM users WHERE name = '%s'", $name)); // corpus: vulnerable semgrep=none
    }
}
