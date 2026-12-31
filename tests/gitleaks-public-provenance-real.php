<?php

declare(strict_types=1);

/* Exercise the actual adapter and pinned scanner against the exact audited public source. */
require __DIR__ . '/../vendor/autoload.php';

use KaririCode\Devkit\Security\BoundedResult;
use KaririCode\Devkit\Security\ExecutionOutcome;
use KaririCode\Devkit\Security\GitleaksAdapter;
use KaririCode\Devkit\Security\SecurityFinding;
use KaririCode\Devkit\Security\SecurityFindingRecord;
use KaririCode\Devkit\ValueObject\Sha256;

$binary = $argv[1] ?? '';
$source = $argv[2] ?? '';
if (! is_executable($binary) || hash_file('sha256', $binary) !== '88f91962aa2f93ac6ab281d553b9e125f5197bbbce38f9f2437f7299c32e5509' || ! is_dir($source)) {
    fwrite(STDERR, "usage: php tests/gitleaks-public-provenance-real.php <pinned-gitleaks> <audited-redis-source>\n");
    exit(2);
}
$root = sys_get_temp_dir() . '/kcode-public-provenance-' . bin2hex(random_bytes(6));
mkdir($root . '/app/.github/workflows', 0o700, true);
mkdir($root . '/app/src/Core/Catalog/Generated', 0o700, true);
mkdir($root . '/workspace', 0o700, true);
$record = json_decode((string) file_get_contents(__DIR__ . '/../resources/security/public-valkey-provenance.json'), true, flags: JSON_THROW_ON_ERROR);
$manifest = 'composer.json';
$workflow = '.github/workflows/ci.yml';
$catalog = 'src/Core/Catalog/Generated/CommandTable.php';
$sources = [$manifest => $record['project_manifest_sha256']];
foreach ($record['occurrences'] as $occurrence) {
    $sources[$occurrence['path']] = $occurrence['source_sha256'];
}
foreach ($sources as $path => $digest) {
    $bytes = file_get_contents($source . '/' . $path);
    if (false === $bytes || hash('sha256', $bytes) !== $digest) {
        throw new RuntimeException('Audited source identity mismatch: ' . $path);
    }
    file_put_contents($root . '/app/' . $path, $bytes);
}

function scan(string $binary, string $root): array
{
    $adapter = new GitleaksAdapter('8.30.1', Sha256::from(hash_file('sha256', $binary)), $root . '/app', $root . '/workspace');
    $command = [$binary, ...$adapter->arguments()];
    $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $root . '/app');
    $output = stream_get_contents($pipes[1]);
    $log = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $status = proc_close($process);
    if ($status !== 3) {
        throw new RuntimeException("Unexpected scanner exit: {$status}");
    }
    $normalized = $adapter->normalize(new BoundedResult(ExecutionOutcome::Completed, $status, $output, $log));
    $findings = array_map(static function (SecurityFinding $finding): string {
        $data = SecurityFindingRecord::fields($finding);

        return $data['rule'] . ' ' . $data['subject'] . ':' . $data['line'] . ':' . $data['severity'];
    }, $normalized);
    sort($findings);

    return $findings;
}

function requireFindings(array $actual, array $expected): void
{
    sort($expected);
    if ($actual !== $expected) {
        throw new RuntimeException('Unexpected normalized findings: ' . json_encode($actual, JSON_THROW_ON_ERROR));
    }
}

try {
    $known = ['generic-api-key .github/workflows/ci.yml:38', 'generic-api-key src/Core/Catalog/Generated/CommandTable.php:34', 'generic-api-key src/Core/Catalog/Generated/CommandTable.php:35'];
    requireFindings(scan($binary, $root), array_map(static fn(string $finding): string => $finding . ':info', $known));
    $workflowBytes = (string) file_get_contents($root . '/app/' . $workflow);
    $catalogBytes = (string) file_get_contents($root . '/app/' . $catalog);
    $manifestBytes = (string) file_get_contents($root . '/app/' . $manifest);

    // A duplicate at a different line or a moved original changes the exact file hash.
    file_put_contents($root . '/app/' . $workflow, "\n" . $workflowBytes);
    requireFindings(scan($binary, $root), ['generic-api-key .github/workflows/ci.yml:39:unknown', $known[1] . ':info', $known[2] . ':info']);
    file_put_contents($root . '/app/' . $workflow, $workflowBytes . "\n  VALKEY_COMMIT: " . $record['revision'] . "\n");
    $duplicated = scan($binary, $root);
    if (! in_array($known[0] . ':unknown', $duplicated, true) || count($duplicated) !== 4 || count(array_filter($duplicated, static fn(string $finding): bool => str_ends_with($finding, ':unknown'))) !== 2) {
        throw new RuntimeException('Duplicate public assignment not refused.');
    }
    file_put_contents($root . '/app/' . $workflow, $workflowBytes);

    // Any neighboring change, even a comment, invalidates the whole audited file.
    file_put_contents($root . '/app/' . $catalog, $catalogBytes . "\n// changed source\n");
    requireFindings(scan($binary, $root), [$known[0] . ':info', $known[1] . ':unknown', $known[2] . ':unknown']);
    file_put_contents($root . '/app/' . $catalog, $catalogBytes . "\n    public const string API_TOKEN = '" . hash('sha256', 'non-public test token') . "';\n");
    $changed = scan($binary, $root);
    if (count($changed) !== 4 || count(array_filter($changed, static fn(string $finding): bool => str_ends_with($finding, ':unknown'))) !== 3) {
        throw new RuntimeException('Adjacent finding not retained.');
    }
    file_put_contents($root . '/app/' . $catalog, $catalogBytes);

    // Matching name with different manifest bytes is insufficient.
    file_put_contents($root . '/app/' . $manifest, $manifestBytes . "\n");
    requireFindings(scan($binary, $root), array_map(static fn(string $finding): string => $finding . ':unknown', $known));
    file_put_contents($root . '/app/' . $manifest, $manifestBytes);

    file_put_contents($root . '/app/other.php', "    public const string VALKEY_COMMIT = '" . $record['revision'] . "';\n");
    requireFindings(scan($binary, $root), [...array_map(static fn(string $finding): string => $finding . ':info', $known), 'generic-api-key other.php:1:unknown']);
    echo "PASS: all 3 exact audited provenance findings retained as informational; moved, duplicated, changed, adjacent credential, changed project manifest and other-path controls blocking.\n";
} finally {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $entry) {
        $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
    }
    rmdir($root);
}
