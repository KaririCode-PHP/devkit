<?php

declare(strict_types=1);

namespace Corpus;

use PDO;

/** Request data made safe before it reaches a sink: no marked line is reported. */
final class Escaped
{
    public function sqlPrepared(PDO $pdo): void
    {
        $statement = $pdo->prepare('SELECT * FROM users WHERE name = :name'); // corpus: safe psalm-taint=none semgrep=none
        $statement->execute(['name' => (string) $_GET['name']]); // corpus: safe psalm-taint=none
    }

    public function sqlIntegerCast(PDO $pdo): void
    {
        $pdo->query('SELECT * FROM users WHERE id = ' . (int) $_GET['id']); // corpus: safe psalm-taint=none semgrep=none
    }

    public function htmlEscaped(): void
    {
        echo '<p>' . htmlspecialchars((string) $_GET['q'], ENT_QUOTES) . '</p>'; // corpus: safe psalm-taint=none
    }

    public function htmlInteger(): void
    {
        echo '<p>Page ' . (int) $_GET['page'] . '</p>'; // corpus: safe psalm-taint=none
    }

    public function shellEscaped(): void
    {
        shell_exec('ping -c 1 ' . escapeshellarg((string) $_GET['host'])); // corpus: safe psalm-taint=none
    }

    public function includeMapped(): void
    {
        $page = match ((string) $_GET['page']) {
            'about' => 'about.php',
            'contact' => 'contact.php',
            default => 'home.php',
        };
        include $page; // corpus: safe psalm-taint=none
    }

    public function includeAllowlisted(): void
    {
        $page = (string) $_GET['page'];
        if (in_array($page, ['about', 'contact'], true)) {
            include $page . '.php'; // corpus: safe psalm-taint=none
        }
    }

    public function readBaseName(): string
    {
        return (string) file_get_contents('/var/data/' . basename((string) $_GET['file'])); // corpus: safe psalm-taint=none
    }
}
