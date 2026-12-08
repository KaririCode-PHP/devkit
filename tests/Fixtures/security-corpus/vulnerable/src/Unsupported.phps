<?php

declare(strict_types=1);

namespace Corpus;

use PDO;

/** Vulnerable flows the taint analysis does not report: each marked line is a known blind spot. */
final class Unsupported
{
    /** A request header read from $_SERVER is not a taint source. */
    public function serverHeader(PDO $pdo): void
    {
        $pdo->query("INSERT INTO visits (ip) VALUES ('" . (string) $_SERVER['HTTP_X_FORWARDED_FOR'] . "')"); // corpus: vulnerable psalm-taint=none semgrep=kcode.php.sql-built-by-concatenation
    }

    /** The raw request body is not a taint source. */
    public function rawBody(): void
    {
        echo '<pre>' . (string) file_get_contents('php://input') . '</pre>'; // corpus: vulnerable psalm-taint=none
    }

    /** Second-order flow: the value was stored earlier and is read back from the database. */
    public function stored(PDO $pdo): void
    {
        $row = (array) $pdo->query('SELECT bio FROM users LIMIT 1')->fetch(PDO::FETCH_ASSOC);
        echo '<p>' . (string) $row['bio'] . '</p>'; // corpus: vulnerable psalm-taint=none
    }

    /** A request object without taint annotations: no framework plugin is loaded. */
    public function frameworkRequest(ServerRequest $request, PDO $pdo): void
    {
        $pdo->exec("DELETE FROM users WHERE name = '" . $request->query('name') . "'"); // corpus: vulnerable psalm-taint=none semgrep=kcode.php.sql-built-by-concatenation
    }

    /** Taint passed as an argument to a closure is not followed into the closure. */
    public function closure(): void
    {
        $render = static function (string $text): void {
            echo '<p>' . $text . '</p>'; // corpus: vulnerable psalm-taint=none
        };
        $render((string) $_GET['text']);
    }

    /** mail() is not a sink: additional headers accept injected lines. */
    public function mailHeader(): void
    {
        mail('ops@example.org', 'Contact', 'Hello', 'From: ' . (string) $_POST['from']); // corpus: vulnerable psalm-taint=none
    }

    /** Taint::sqlPdo() reaches PDO::query() by a shorter path, which hides this longer one. */
    public function maskedByShorterFlow(PDO $pdo): void
    {
        $this->lookup($pdo, (string) $_GET['id']);
    }

    private function lookup(PDO $pdo, string $id): void
    {
        $pdo->query('SELECT * FROM orders WHERE id = ' . $id); // corpus: vulnerable psalm-taint=none semgrep=kcode.php.sql-built-by-concatenation
    }
}

interface ServerRequest
{
    public function query(string $name): string;
}
