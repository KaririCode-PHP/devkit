<?php

declare(strict_types=1);

use KaririCode\Devkit\Security\BoundedResult;
use KaririCode\Devkit\Security\ComposerAuditAdapter;
use KaririCode\Devkit\Security\ExecutionOutcome;
use KaririCode\Devkit\Security\SecurityConfiguration;
use KaririCode\Devkit\Security\SecurityOrchestrator;
use KaririCode\Devkit\Security\SecurityPolicy;

spl_autoload_register(static function (string $class): void {
    $prefix = 'KaririCode\\Devkit\\Security\\';
    if (str_starts_with($class, $prefix)) {
        require dirname(__DIR__) . '/src/Security/' . substr($class, strlen($prefix)) . '.php';
    }
});

(static function (): void {
    $checks = 0;
    $check = static function (bool $condition, string $label) use (&$checks): void {
        if (! $condition) {
            throw new RuntimeException('Composer regression failed: ' . $label);
        }
        ++$checks;
        fwrite(STDOUT, 'PASS ' . $label . PHP_EOL);
    };
    $adapter = new ComposerAuditAdapter('2.10.0', str_repeat('a', 64));
    $clean = '{"advisories":[],"abandoned":[]}';
    $vulnerable = '{"advisories":{"example/package":[{"advisoryId":"PKSA-test-1234-5678","packageName":"example/package","severity":"high","cve":"CVE-2025-12345","title":"secret-canary"}]},"abandoned":[]}';
    $abandoned = '{"advisories":[],"abandoned":{"example/package":null}}';
    $result = static fn (string $json, int $code = 0, string $stderr = ''): BoundedResult => new BoundedResult(ExecutionOutcome::Completed, $code, $json, $stderr);
    $check([] === $adapter->normalize($result($clean)), 'clean report');
    $finding = $adapter->normalize($result($vulnerable, 1))[0];
    $check('high' === $finding->toArray()['severity'] && 'example/package' === $finding->toArray()['subject'], 'advisory normalized');
    $check(! str_contains($finding->canonicalJson(), 'secret-canary'), 'raw advisory title omitted');
    $check('unknown' === $adapter->normalize($result(str_replace('"high"', 'null', $vulnerable), 1))[0]->toArray()['severity'], 'unknown severity preserved');
    $check('composer-abandoned' === $adapter->normalize($result($abandoned, 2))[0]->toArray()['rule'], 'legacy abandoned exit');
    $check(1 === count($adapter->normalize($result($abandoned, 1))), 'modern abandoned exit');
    $check([] === $adapter->normalize($result('{"advisories":{},"abandoned":{},"filter":[],"cooldown":[]}')), 'modern empty optional categories');
    foreach ([[$clean, 1, ''], [$vulnerable, 0, ''], ['{}', 0, ''], ['broken', 1, ''], [$clean, 0, 'network failure'], [$clean, 4, ''], [str_replace('"abandoned":[]', '"abandoned":[],"ignored-advisories":{"example/package":[]}', $clean), 0, ''], ['{"advisories":[],"abandoned":[],"unreachable-repositories":["x"]}', 0, ''], [str_replace('example/package","severity', 'other/package","severity', $vulnerable), 1, ''], ['{"advisories":[],"abandoned":[],"filter":{"x":[]}}', 1, '']] as $i => [$json, $code, $stderr]) {
        try {
            $adapter->normalize($result($json, $code, $stderr));
            $check(false, 'invalid report ' . $i);
        } catch (InvalidArgumentException|JsonException) {
            $check(true, 'invalid report rejected ' . $i);
        }
    }
    $root = sys_get_temp_dir() . '/kcode-composer-' . bin2hex(random_bytes(16));
    if (! mkdir($root, 0o700)) {
        throw new RuntimeException('Cannot create fixture directory.');
    }
    $path = $root . '/composer';

    try {
        foreach ([[$clean, 0, true], [$vulnerable, 1, false], ['broken', 1, false]] as $i => [$json, $code, $passed]) {
            file_put_contents($path, '#!/usr/bin/env php' . "\n<?php echo " . var_export($json, true) . '; exit(' . $code . ');');
            chmod($path, 0o700);
            $pin = hash_file('sha256', $path);
            if (false === $pin) {
                throw new RuntimeException('Cannot hash fixture.');
            }
            $config = SecurityConfiguration::fromJson(json_encode(['schema_version' => '1.0', 'required' => ['composer-audit'], 'providers' => [['id' => 'composer-audit', 'version' => '2.10.0', 'path' => $path, 'sha256' => $pin, 'timeout_ms' => 5000, 'output_bytes' => 4096]]], JSON_THROW_ON_ERROR));
            $policy = SecurityPolicy::fromArray(['schema_version' => '1.0', 'minimum_blocking_severity' => 'info']);
            $run = new SecurityOrchestrator()->run($config, $policy, $root, str_repeat('a', 40), str_repeat('b', 64), false, [new ComposerAuditAdapter('2.10.0', $pin)], ['COMPOSER_HOME' => $root]);
            $check($passed === $run['decision']['passed'], 'pinned process outcome ' . $i);
            $check(! str_contains($run['evidence'], 'secret-canary'), 'safe evidence ' . $i);
        }
        unlink($path);
        $run = new SecurityOrchestrator()->run($config, $policy, $root, str_repeat('a', 40), str_repeat('b', 64), false, [new ComposerAuditAdapter('2.10.0', $pin)]);
        $check(in_array('incomplete:composer-audit:unavailable', $run['decision']['reasons'], true), 'missing pinned tool blocks');
    } finally {
        if (is_file($path)) {
            unlink($path);
        }
        rmdir($root);
    }
    fwrite(STDOUT, sprintf("Composer security preflight: %d checks passed (%s).\n", $checks, PHP_VERSION));
})();
