<?php

declare(strict_types=1);

namespace Corpus;

use PDO;

/** Safe code a detector reports anyway: each marked line is a known false positive. */
final class FalseAlarms
{
    /** The value is validated against a strict pattern before use. */
    public function shellValidated(): void
    {
        $host = (string) $_GET['host'];
        if (1 === preg_match('/\A[a-z0-9.-]{1,253}\z/', $host)) {
            exec('ping -c 1 ' . $host); // corpus: safe psalm-taint=TaintedShell
        }
    }

    /** urlencode() leaves no line break to inject a header with. */
    public function redirectEncoded(): void
    {
        header('Location: /search?q=' . urlencode((string) $_GET['q'])); // corpus: safe psalm-taint=TaintedHeader
    }

    /** No class can be instantiated. */
    public function restoreWithoutClasses(): mixed
    {
        return unserialize((string) $_COOKIE['state'], ['allowed_classes' => false]); // corpus: safe psalm-taint=TaintedUnserialize semgrep=none
    }

    /** The encoded output holds no markup character. */
    public function jsonResponse(): void
    {
        echo json_encode(['q' => (string) $_GET['q']], JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); // corpus: safe psalm-taint=TaintedHtml+TaintedTextWithQuotes
    }

    /** The column name comes from a fixed list. */
    public function sqlAllowlistedColumn(PDO $pdo): void
    {
        $pdo->query('SELECT * FROM users ORDER BY ' . self::column((string) $_GET['sort'])); // corpus: safe psalm-taint=none semgrep=kcode.php.sql-built-by-concatenation
    }

    /** A file is hashed, not a password: only its name mentions one. */
    public function passwordFileDigest(string $passwordFile): string
    {
        return hash('sha256', (string) file_get_contents($passwordFile)); // corpus: safe semgrep=kcode.php.weak-password-hash
    }

    private static function column(string $name): string
    {
        return match ($name) {
            'email' => 'email',
            default => 'name',
        };
    }
}
