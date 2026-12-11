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

$patterns = [
    'private key' => '/-----BEGIN (?:RSA |EC |DSA |OPENSSH |PGP |ENCRYPTED )?PRIVATE KEY-----/',
    'AWS access key id' => '/\b(?:AKIA|ASIA)[0-9A-Z]{16}\b/',
    'GitHub token' => '/\bgh[pousr]_[A-Za-z0-9]{36,}\b/',
    'Slack token' => '/\bxox[abposr]-[A-Za-z0-9-]{10,}\b/',
    // An IP address or localhost and a port before the @, as in http://127.0.0.1:8080@example.com, are a host
    // and not a user and a password: URL-confusion test vectors have that shape.
    'credential in a URL' => '#\b[a-z][a-z0-9+.-]*://(?!(?:\d{1,3}(?:\.\d{1,3}){3}|\[[0-9a-f:.]+\]|localhost):\d{1,5}@)[^\s:/@]+:[^\s/@]{3,}@#i',
    'hard-coded secret' => '/\b(?:password|passwd|secret|api[_-]?key|access[_-]?token|auth[_-]?token)\b\s*(?:=>|[:=])\s*[\'"][^\'"\s]{12,}[\'"]/i',
];

$scan = static function (string $root) use ($patterns): array {
    $findings = [];
    $files = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
        new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
        static fn (SplFileInfo|string $entry): bool => ! in_array($entry instanceof SplFileInfo ? $entry->getFilename() : basename($entry), ['vendor', 'build', '.git'], true),
    ));

    foreach ($files as $file) {
        if (! $file instanceof SplFileInfo || $file->isLink() || ! $file->isFile() || $file->getSize() > 1_048_576) {
            continue;
        }

        $text = file_get_contents($file->getPathname());
        if ($text === false) {
            throw new RuntimeException('Cannot read scan candidate: ' . $file->getPathname());
        }

        if (str_contains($text, "\0")) {
            continue;
        }

        foreach ($patterns as $label => $pattern) {
            $count = preg_match_all($pattern, $text, $matches, PREG_OFFSET_CAPTURE);
            if ($count === false) {
                throw new RuntimeException('Secret pattern evaluation failed: ' . $label);
            }
            if ($count > 0) {
                foreach ($matches[0] as [, $offset]) {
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

$arguments = array_slice($argv, 1);
if (! in_array($arguments, [[], ['--self-test']], true)) {
    fwrite(STDERR, "Usage: kcode secret:scan [--self-test]\n");
    exit(2);
}

if ($arguments === ['--self-test']) {
    $sandbox = sys_get_temp_dir() . '/secret-scan-' . bin2hex(random_bytes(4));
    mkdir($sandbox);
    file_put_contents($sandbox . '/planted.env', 'AWS_KEY=AKIA' . strtoupper(bin2hex(random_bytes(8))) . "\n");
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
