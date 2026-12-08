<?php

declare(strict_types=1);

namespace Corpus;

use DOMDocument;
use DOMXPath;
use mysqli;
use PDO;

/** Request data that reaches a sink: every marked line is a vulnerability the taint analysis reports. */
final class Taint
{
    public function sqlPdo(PDO $pdo): void
    {
        $pdo->query("SELECT * FROM users WHERE name = '" . (string) $_GET['name'] . "'"); // corpus: vulnerable psalm-taint=TaintedSql semgrep=kcode.php.sql-built-by-concatenation
    }

    public function sqlMysqli(mysqli $link): void
    {
        mysqli_query($link, 'SELECT * FROM users WHERE id = ' . (string) $_GET['id']); // corpus: vulnerable psalm-taint=TaintedSql semgrep=kcode.php.sql-built-by-concatenation
    }

    public function sqlInterpolated(PDO $pdo): void
    {
        $name = (string) $_POST['name'];
        $pdo->exec("DELETE FROM users WHERE name = '{$name}'"); // corpus: vulnerable psalm-taint=TaintedSql semgrep=kcode.php.sql-built-by-concatenation
    }

    public function sqlThroughParameter(PDO $pdo): void
    {
        $this->prepareLookup($pdo, (string) $_REQUEST['email']);
    }

    private function prepareLookup(PDO $pdo, string $email): void
    {
        $pdo->prepare("SELECT * FROM users WHERE email = '" . $email . "'"); // corpus: vulnerable psalm-taint=TaintedSql semgrep=kcode.php.sql-built-by-concatenation
    }

    public function html(): void
    {
        echo '<p>' . (string) $_GET['q'] . '</p>'; // corpus: vulnerable psalm-taint=TaintedHtml+TaintedTextWithQuotes
    }

    public function htmlThroughArray(): void
    {
        $parameters = ['q' => (string) $_GET['q']];
        echo sprintf('<b>%s</b>', $parameters['q']); // corpus: vulnerable psalm-taint=TaintedHtml+TaintedTextWithQuotes
    }

    public function htmlFromJson(): void
    {
        $data = (array) json_decode((string) $_POST['json'], true);
        echo '<p>' . (string) $data['name'] . '</p>'; // corpus: vulnerable psalm-taint=TaintedHtml+TaintedTextWithQuotes
    }

    public function htmlThroughProperty(): void
    {
        $profile = new Profile();
        $profile->name = (string) $_GET['name'];
        echo '<p>' . $profile->name . '</p>'; // corpus: vulnerable psalm-taint=TaintedHtml+TaintedTextWithQuotes
    }

    public function shell(): void
    {
        shell_exec('ping -c 1 ' . (string) $_GET['host']); // corpus: vulnerable psalm-taint=TaintedShell
    }

    public function shellCallback(): void
    {
        array_map('system', [(string) $_GET['command']]); // corpus: vulnerable psalm-taint=TaintedShell
    }

    public function includeFile(): void
    {
        include (string) $_GET['page'] . '.php'; // corpus: vulnerable psalm-taint=TaintedInclude
    }

    public function redirect(): void
    {
        header('Location: ' . (string) $_GET['to']); // corpus: vulnerable psalm-taint=TaintedHeader
    }

    public function restore(): mixed
    {
        return unserialize((string) $_COOKIE['state']); // corpus: vulnerable psalm-taint=TaintedUnserialize semgrep=kcode.php.unserialize-without-allowed-classes
    }

    public function read(): string
    {
        return (string) file_get_contents('/var/data/' . (string) $_GET['file']); // corpus: vulnerable psalm-taint=TaintedFile
    }

    public function evaluate(): mixed
    {
        return eval((string) $_POST['code']); // corpus: vulnerable psalm-taint=TaintedEval semgrep=kcode.php.eval-of-dynamic-code
    }

    public function fetch(): void
    {
        curl_init((string) $_GET['url']); // corpus: vulnerable psalm-taint=TaintedSSRF
    }

    public function dispatch(): mixed
    {
        return call_user_func((string) $_GET['handler']); // corpus: vulnerable psalm-taint=TaintedCallable
    }

    public function dispatchByName(): void
    {
        $function = (string) $_GET['function'];
        $function('argument'); // corpus: vulnerable psalm-taint=TaintedCallable
    }

    public function remember(): void
    {
        setcookie('lang', (string) $_GET['lang']); // corpus: vulnerable psalm-taint=TaintedCookie
    }

    public function xpath(DOMDocument $document): void
    {
        new DOMXPath($document)->query('//user[name="' . (string) $_GET['name'] . '"]'); // corpus: vulnerable psalm-taint=TaintedXpath
    }

    public function importVariables(): void
    {
        extract($_GET); // corpus: vulnerable psalm-taint=TaintedExtract
    }
}

final class Profile
{
    public string $name = '';
}
