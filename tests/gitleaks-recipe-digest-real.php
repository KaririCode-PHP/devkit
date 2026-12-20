<?php

declare(strict_types=1);

/*
 * Real regression of ADR-032 with the pinned Gitleaks: the recipe digests of kariricode.lock pass, and a
 * credential in the same lock or a digest line in another file still blocks.
 * Usage: php tests/gitleaks-recipe-digest-real.php <gitleaks binary>
 * Secret-shaped values are derived at run time and never stored in this repository.
 */

$binary = $argv[1] ?? '';
if (! is_file($binary) || ! is_executable($binary)) {
    fwrite(STDERR, "usage: php tests/gitleaks-recipe-digest-real.php <gitleaks binary>\n");
    exit(2);
}
$source = (string) file_get_contents(__DIR__ . '/../src/Security/GitleaksAdapter.php');
if (1 !== preg_match("/CONFIGURATION = <<<'TOML'\n(.*?)\n\s*TOML;/s", $source, $match)) {
    fwrite(STDERR, "Gitleaks configuration not found.\n");
    exit(1);
}
$configuration = (string) preg_replace('/^ {8}/m', '', $match[1]);
$root = sys_get_temp_dir() . '/kcode-adr032-' . bin2hex(random_bytes(6));
mkdir($root . '/app', 0o700, true);
file_put_contents($root . '/gitleaks.toml', $configuration);
$digest = static fn(string $seed): string => hash('sha256', $seed);
$alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789';
$credential = implode('', array_map(static fn(int $byte): string => $alphabet[$byte % 62], array_values(unpack('C*', substr(hash('sha512', 'adr-032', true), 0, 40)) ?: [])));
$files = [];
foreach (['config/auth.php', 'config/secrets.php', 'src/Security/TokenStore.php', 'config/api_keys.php', 'config/credentials.php', 'config/access.php'] as $path) {
    $files[$path] = $digest($path);
}
$lock = ['kariricode/example' => ['version' => 'v1.0.0', 'files' => $files, 'api_token' => $credential, 'secret' => $digest('secret')]];
file_put_contents($root . '/app/kariricode.lock', json_encode($lock, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
file_put_contents($root . '/app/other.json', json_encode(['x' => ['y' => ['config/auth.php' => $digest('other')]]], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
$command = [$binary, 'dir', '--no-banner', '--no-color', '--redact=100', '--report-format=json', '--report-path=' . $root . '/report.json',
    '--exit-code=3', '--log-level=error', '--ignore-gitleaks-allow', '--config=' . $root . '/gitleaks.toml', '.'];
$process = proc_open($command, [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes, $root . '/app');
$status = is_resource($process) ? proc_close($process) : -1;
$found = [];
foreach ((array) json_decode((string) @file_get_contents($root . '/report.json'), true) as $finding) {
    $found[] = $finding['RuleID'] . ' ' . $finding['File'] . ':' . $finding['StartLine'];
}
sort($found);
$expected = ['generic-api-key kariricode.lock:12', 'generic-api-key kariricode.lock:13', 'generic-api-key other.json:4'];
array_map(unlink(...), glob($root . '/app/*') ?: []);
rmdir($root . '/app');
array_map(unlink(...), glob($root . '/*') ?: []);
rmdir($root);
if (3 !== $status || $found !== $expected) {
    fwrite(STDERR, 'FAIL exit=' . $status . ' findings=' . implode(', ', $found) . "\n");
    exit(1);
}
echo "OK: six recipe digests excepted; credential, non-path digest and other file still reported\n";
