<?php

declare(strict_types=1);

/* Exercise the actual adapter and pinned scanner. Run: php tests/gitleaks-public-provenance-real.php /path/to/gitleaks */
require __DIR__ . '/../vendor/autoload.php';

use KaririCode\Devkit\Security\BoundedResult;
use KaririCode\Devkit\Security\ExecutionOutcome;
use KaririCode\Devkit\Security\GitleaksAdapter;
use KaririCode\Devkit\Security\SecurityFinding;

$binary = $argv[1] ?? '';
if (! is_executable($binary) || hash_file('sha256', $binary) !== '88f91962aa2f93ac6ab281d553b9e125f5197bbbce38f9f2437f7299c32e5509') {
    exit(2);
}
$root = sys_get_temp_dir() . '/kcode-public-provenance-' . bin2hex(random_bytes(6));
mkdir($root . '/app/.github/workflows', 0o700, true);
mkdir($root . '/app/src/Core/Catalog/Generated', 0o700, true);
mkdir($root . '/workspace', 0o700, true);

$record = json_decode((string) file_get_contents(__DIR__ . '/../resources/security/public-valkey-provenance.json'), true, flags: JSON_THROW_ON_ERROR);
$revision = $record['revision'];
$digest = $record['catalog_digest'];
$wrong = hash('sha1', 'changed public provenance');
$unrelated = hash('sha256', 'neighboring non-public test token');
$workflow = $root . '/app/.github/workflows/ci.yml';
$catalog = $root . '/app/src/Core/Catalog/Generated/CommandTable.php';
file_put_contents($workflow, "env:\n  VALKEY_COMMIT: {$revision}\n  VALKEY_COMMIT: {$wrong}\n  KEY_TOKEN: {$unrelated}\n");
file_put_contents($catalog, "<?php\n    public const string VALKEY_COMMIT = '{$revision}';\n    public const string VALKEY_SOURCES_SHA256 = '{$digest}';\n    public const string VALKEY_COMMIT = '{$wrong}';\n");
file_put_contents($root . '/app/other.php', "    public const string VALKEY_COMMIT = '{$revision}';\n");

function scan(string $binary, string $root, string $package): array
{
    file_put_contents($root . '/app/composer.json', json_encode(['name' => $package], JSON_THROW_ON_ERROR));
    $adapter = new GitleaksAdapter('8.30.1', hash_file('sha256', $binary), $root . '/app', $root . '/workspace');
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
        $data = $finding->toArray();

        return $data['rule'] . ' ' . $data['subject'] . ':' . $data['line'] . ':' . $data['severity'];
    }, $normalized);
    sort($findings);

    return $findings;
}

try {
    $redis = scan($binary, $root, 'kariricode/redis');
    $other = scan($binary, $root, 'kariricode/other');
    $blocked = ['generic-api-key .github/workflows/ci.yml:3:unknown', 'generic-api-key .github/workflows/ci.yml:4:unknown', 'generic-api-key other.php:1:unknown', 'generic-api-key src/Core/Catalog/Generated/CommandTable.php:4:unknown'];
    $public = ['generic-api-key .github/workflows/ci.yml:2', 'generic-api-key src/Core/Catalog/Generated/CommandTable.php:2', 'generic-api-key src/Core/Catalog/Generated/CommandTable.php:3'];
    $expected = array_merge($blocked, array_map(static fn(string $finding): string => $finding . ':info', $public));
    $all = array_merge($blocked, array_map(static fn(string $finding): string => $finding . ':unknown', $public));
    sort($expected);
    sort($all);
    if ($redis !== $expected || $other !== $all) {
        throw new RuntimeException('Unexpected findings: ' . json_encode([$redis, $other], JSON_THROW_ON_ERROR));
    }
    echo "PASS: exact public provenance classified; changed, neighboring, other-path and other-project values detected.\n";
} finally {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $entry) {
        $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
    }
    rmdir($root);
}
