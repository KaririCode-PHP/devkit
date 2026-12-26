<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$archive = new Phar($argv[1] ?? $root . '/build/kcode.phar');
$prefix = 'resources/security/portal-npm/';
$expected = [
    'dependency-driver.mjs', 'audit-evidence.mjs', 'inventory.mjs', 'scope.mjs', 'verify.mjs',
    'producer/package.json', 'producer/package-lock.json',
];
foreach ($expected as $file) {
    $path = $prefix . $file;
    if (! isset($archive[$path]) || hash_file('sha256', $root . '/' . $path) !== hash('sha256', $archive[$path]->getContent())) {
        fwrite(STDERR, 'Missing or changed portal verifier resource: ' . $path . PHP_EOL);
        exit(1);
    }
}
foreach (new RecursiveIteratorIterator($archive) as $entry) {
    $path = $entry->getPathname();
    $position = strpos($path, '/' . $prefix);
    if ($position !== false && ! in_array(substr($path, $position + strlen($prefix) + 1), $expected, true)) {
        fwrite(STDERR, 'Unexpected portal verifier resource: ' . $path . PHP_EOL);
        exit(1);
    }
}
echo 'PASS: exact seven inert portal verifier files' . PHP_EOL;
