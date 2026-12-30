<?php

declare(strict_types=1);

/*
 * Secret scan for `composer security` (KaririCode Specification §29.1 and
 * §32): fails when a text file holds something shaped like a credential.
 * vendor/, build/ and .git/ are skipped.
 *
 * Usage: kcode secret:scan [--self-test]; any other argument exits 2.
 * --self-test plants a fake key in a temporary directory and fails unless the
 * scan reports it, so a broken pattern cannot pass silently.
 */

const HARD_CODED_SECRET = 'hard-coded secret';

/** The largest file that is read: 1 MiB. */
const MAX_FILE_BYTES = 1_048_576;

/** The one argument that is accepted. */
const SELF_TEST = '--self-test';

/** How the notice of fwrite() names a pipe whose reader is gone (EPIPE). */
const BROKEN_PIPE = 'errno=32 ';

$patterns = [
    'private key' => '/-----BEGIN (?:RSA |EC |DSA |OPENSSH |PGP |ENCRYPTED )?PRIVATE KEY-----/',
    'AWS access key id' => '/\b(?:AKIA|ASIA)[0-9A-Z]{16}\b/',
    'GitHub token' => '/\bgh[pousr]_[A-Za-z0-9]{36,}\b/',
    'Slack token' => '/\bxox[abposr]-[A-Za-z0-9-]{10,}\b/',
    // An IP address or localhost and a port before the @, as in http://127.0.0.1:8080@example.com, are a host
    // and not a user and a password: URL-confusion test vectors have that shape.
    'credential in a URL' => '#\b[a-z][a-z0-9+.-]*://(?!(?:\d{1,3}(?:\.\d{1,3}){3}|\[[0-9a-f:.]+\]|localhost):\d{1,5}@)[^\s:/@]+:[^\s/@]{3,}@#i',
    HARD_CODED_SECRET => '/\b(?:password|passwd|secret|api[_-]?key|access[_-]?token|auth[_-]?token)\b\s*(?:=>|[:=])\s*[\'"][^\'"\s]{12,}[\'"]/i',
];

// psql's colon followed immediately by a single-quoted name denotes an
// externally supplied value, not the password itself. Recognize only the
// unambiguous first CREATE ROLE statement of an explicit psql script. Do not
// ignore a whole line/file or attempt to infer SQL lexical state after code.
//
// https://www.postgresql.org/docs/17/app-psql.html#APP-PSQL-INTERPOLATION
// https://www.postgresql.org/docs/17/sql-createrole.html
$psqlPasswordBinding = static function (string $text): ?int {
    $pattern = <<<'REGEX'
        ~\A[ \t]*\\set[ \t]+ON_ERROR_STOP[ \t]+on[ \t]*\r?\n
        (?:[ \t]*+(?:--[^\r\n]*+)?\r?\n)*+
        [ \t]*(?i:CREATE[ \t]+ROLE[ \t]+[A-Z_][A-Z0-9_]*[ \t]+
        (?:WITH[ \t]+)?
        (?:(?:LOGIN|NOLOGIN|SUPERUSER|NOSUPERUSER|CREATEDB|NOCREATEDB|CREATEROLE|NOCREATEROLE|INHERIT|NOINHERIT|REPLICATION|NOREPLICATION|BYPASSRLS|NOBYPASSRLS)[ \t]+)*
        (?<binding>PASSWORD[ \t]+:'(?<name>[A-Z_][A-Z0-9_]*)'))[ \t]*;[ \t]*(?:\r?\n|\z)~x
        REGEX;
    $matched = preg_match($pattern, $text, $matches, PREG_OFFSET_CAPTURE);
    if ($matched === false) {
        throw new RuntimeException('Secret pattern evaluation failed: psql password binding');
    }
    if ($matched === 0) {
        return null;
    }

    // A second occurrence could be a local assignment rather than an
    // externally supplied variable. Leave this ambiguity as a finding.
    return substr_count($text, $matches['name'][0]) === 1 ? $matches['binding'][1] : null;
};

$scan = static function (string $root) use ($patterns, $psqlPasswordBinding): array {
    $findings = [];
    $files = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
        new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
        static fn(SplFileInfo|string $entry): bool => ! in_array($entry instanceof SplFileInfo ? $entry->getFilename() : basename($entry), ['vendor', 'build', '.git'], true),
    ));

    foreach ($files as $file) {
        if (! $file instanceof SplFileInfo || $file->isLink() || ! $file->isFile() || $file->getSize() > MAX_FILE_BYTES) {
            continue;
        }

        $text = @file_get_contents($file->getPathname());
        if ($text === false) {
            throw new RuntimeException('Cannot read scan candidate: ' . $file->getPathname());
        }

        if (str_contains($text, "\0")) {
            continue;
        }

        $filePatterns = $patterns;
        $psqlOffset = null;
        if (strtolower($file->getExtension()) === 'sql') {
            $psqlOffset = $psqlPasswordBinding($text);
            // A direct SQL password literal is not a variable binding, and
            // must be reported even without an assignment separator.
            $filePatterns['hard-coded SQL password'] = '/\bPASSWORD\s+(?:(?:E|U&)?[\'](?:[^\']|[\'][\'])|(?<delimiter>\$(?:[A-Z_][A-Z0-9_]*)?\$)(?!\k<delimiter>))/i';
        }

        foreach ($filePatterns as $label => $pattern) {
            $count = preg_match_all($pattern, $text, $matches, PREG_OFFSET_CAPTURE);
            if ($count === false) {
                throw new RuntimeException('Secret pattern evaluation failed: ' . $label);
            }
            if ($count > 0) {
                foreach ($matches[0] as [, $offset]) {
                    if ($label === HARD_CODED_SECRET && $offset === $psqlOffset) {
                        continue;
                    }
                    $line = substr_count($text, "\n", 0, $offset) + 1;
                    $relative = substr($file->getPathname(), strlen($root) + 1);
                    // Never allow terminal escape sequences or forged lines in diagnostics.
                    $safePath = addcslashes($relative, "\x00..\x1f\x7f");
                    $findings[] = sprintf('%s:%d: %s', $safePath, $line, $label);
                }
            }
        }
    }

    sort($findings, SORT_STRING);

    return $findings;
};

// A reader that closed the pipe, as `head` does, has what it wants: the lines after that are not an error.
set_error_handler(static fn(int $level, string $message): bool => str_contains($message, BROKEN_PIPE), E_NOTICE);

// What was not read was not scanned, which is neither a pass nor a finding.
set_exception_handler(static function (Throwable $failure): never {
    fwrite(STDERR, 'secret-scan: the scan did not complete. ' . addcslashes($failure->getMessage(), "\x00..\x1f\x7f") . "\n");
    exit(2);
});

$arguments = array_slice($argv, 1);
if (! in_array($arguments, [[], [SELF_TEST]], true)) {
    fwrite(STDERR, "Usage: kcode secret:scan [--self-test]\n");
    exit(2);
}

if ($arguments === [SELF_TEST]) {
    $sandbox = sys_get_temp_dir() . '/secret-scan-' . bin2hex(random_bytes(4));
    if (! @mkdir($sandbox) || @file_put_contents($sandbox . '/planted.env', 'AWS_KEY=AKIA' . strtoupper(bin2hex(random_bytes(8))) . "\n") === false) {
        throw new RuntimeException('Cannot write to ' . sys_get_temp_dir());
    }
    $found = $scan($sandbox);
    unlink($sandbox . '/planted.env');
    rmdir($sandbox);
    fwrite(STDOUT, [] === $found ? "secret-scan self-test: FAILED (planted key not found)\n" : "secret-scan self-test: ok\n");
    exit([] === $found ? 1 : 0);
}

$root = getcwd();
if ($root === false) {
    throw new RuntimeException('Project directory unavailable.');
}

$findings = $scan($root);

foreach ($findings as $finding) {
    fwrite(STDERR, $finding . "\n");
}

fwrite(STDOUT, sprintf("secret-scan: %d finding(s)\n", count($findings)));
exit([] === $findings ? 0 : 1);
