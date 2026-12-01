<?php

declare(strict_types=1);

/*
 * Writes a CycloneDX 1.5 SBOM of this package from composer.json and
 * composer.lock (Spec V4.3.3 §32). Runtime packages are "required"; the
 * development toolchain is "excluded" because it never ships (§19.6).
 *
 * Usage: kcode sbom [output]. The version comes from
 * COMPOSER_ROOT_VERSION (a leading "v" is dropped) and defaults to dev-main.
 */

$root = getcwd();
if ($root === false) {
    throw new RuntimeException('Project directory unavailable.');
}

$read = static function (string $file): array {
    $data = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);

    return is_array($data) ? $data : throw new RuntimeException($file . ' is not a JSON object.');
};

$text = static fn(mixed $value): string => is_scalar($value) ? (string) $value : '';

$licenses = static fn(mixed $ids): array => array_map(
    static fn(mixed $id): array => ['license' => preg_match('/^[A-Za-z0-9.+-]+$/', $text($id)) === 1 ? ['id' => $text($id)] : ['name' => $text($id)]],
    array_values((array) $ids),
);

$component = static function (array $package, string $scope) use ($licenses, $text): array {
    $name = $text($package['name'] ?? '');
    $version = ltrim($text($package['version'] ?? ''), 'v');
    [$group, $short] = array_pad(explode('/', $name, 2), 2, '');
    $purl = sprintf('pkg:composer/%s@%s', $name, $version);
    $entry = ['type' => 'library', 'bom-ref' => $purl, 'group' => $group, 'name' => $short, 'version' => $version, 'scope' => $scope, 'purl' => $purl];

    if (($package['license'] ?? []) !== []) {
        $entry['licenses'] = $licenses($package['license']);
    }

    $dist = $package['dist'] ?? [];
    $shasum = is_array($dist) ? $dist['shasum'] ?? '' : '';
    if (is_string($shasum) && $shasum !== '') {
        $entry['hashes'] = [['alg' => 'SHA-1', 'content' => $shasum]];
    }

    return $entry;
};

$composer = $read($root . '/composer.json');
$lock = $read($root . '/composer.lock');
$runtime = (array) ($lock['packages'] ?? []);
$development = (array) ($lock['packages-dev'] ?? []);
// The toolchain is installed by kcode (ADR-010); its lock lists the development components.
if (is_file($root . '/.kcode/composer.lock')) {
    $toolchain = $read($root . '/.kcode/composer.lock');
    $development = [...$development, ...(array) ($toolchain['packages'] ?? []), ...(array) ($toolchain['packages-dev'] ?? [])];
}

$version = ltrim((string) (getenv('COMPOSER_ROOT_VERSION') ?: 'dev-main'), 'v');
$name = $text($composer['name'] ?? '');
[$group, $short] = array_pad(explode('/', $name, 2), 2, '');
$purl = sprintf('pkg:composer/%s@%s', $name, $version);

$bytes = random_bytes(16);
$bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
$bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

// A bom-ref must be unique, even if two Composer locks contain the same package.
$components = [];
foreach ($runtime as $package) {
    $entry = $component((array) $package, 'required');
    $components[$entry['bom-ref']] = $entry;
}
foreach ($development as $package) {
    $entry = $component((array) $package, 'excluded');
    $components[$entry['bom-ref']] ??= $entry;
}
$bom = [
    'bomFormat' => 'CycloneDX',
    'specVersion' => '1.5',
    'serialNumber' => 'urn:uuid:' . vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4)),
    'version' => 1,
    'metadata' => [
        'timestamp' => gmdate('Y-m-d\TH:i:s\Z'),
        'tools' => ['components' => [['type' => 'application', 'author' => 'KaririCode', 'name' => 'kcode sbom']]],
        'component' => ['type' => 'library', 'bom-ref' => $purl, 'group' => $group, 'name' => $short, 'version' => $version, 'purl' => $purl, 'licenses' => $licenses($composer['license'] ?? [])],
    ],
    'components' => array_values($components),
];

$output = $argv[1] ?? 'sbom.cdx.json';
if (file_put_contents($output, json_encode($bom, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n") === false) {
    throw new RuntimeException('Cannot write SBOM: ' . $output);
}
$runtimeCount = count(array_filter($components, static fn(array $entry): bool => $entry['scope'] === 'required'));
fwrite(STDOUT, sprintf("%s: %s %s, %d runtime and %d development components\n", $output, $name, $version, $runtimeCount, count($components) - $runtimeCount));
