<?php

declare(strict_types=1);

use KaririCode\Devkit\Security\BoundedResult;
use KaririCode\Devkit\Security\EvidenceReplayGuard;
use KaririCode\Devkit\Security\EvidenceSignature;
use KaririCode\Devkit\Security\ExecutionOutcome;
use KaririCode\Devkit\Security\PinnedProviderExecutor;
use KaririCode\Devkit\Security\ProtectedSourceMeasurement;
use KaririCode\Devkit\Security\ProtectedToolStore;
use KaririCode\Devkit\Security\SecurityConfiguration;
use KaririCode\Devkit\Security\SecurityEvidence;
use KaririCode\Devkit\Security\SecurityOrchestrator;
use KaririCode\Devkit\Security\SecurityPolicy;
use KaririCode\Devkit\Security\SecurityProviderAdapter;

spl_autoload_register(static function (string $class): void {
    $prefix = 'KaririCode\\Devkit\\Security\\';
    if (str_starts_with($class, $prefix)) {
        require dirname(__DIR__) . '/src/Security/' . substr($class, \strlen($prefix)) . '.php';
    }
});

(static function (): void {
    $checks = 0;
    $check = static function (bool $condition, string $label) use (&$checks): void {
        if (! $condition) {
            throw new RuntimeException('Closure regression failed: ' . $label);
        }
        ++$checks;
        fwrite(STDOUT, 'PASS ' . $label . PHP_EOL);
    };
    $reject = static function (callable $operation, string $label) use ($check): void {
        try {
            $operation();
        } catch (InvalidArgumentException|RuntimeException) {
            $check(true, $label);

            return;
        }
        $check(false, $label);
    };
    $root = sys_get_temp_dir() . '/kcode-closure-' . bin2hex(random_bytes(16));
    if (! mkdir($root, 0o700)) {
        throw new RuntimeException('Cannot create fixture directory.');
    }
    $tree = $root . '/source';
    $store = $root . '/tools';
    $replay = $root . '/replay';

    try {
        foreach ([$tree, $store, $replay] as $directory) {
            if (! mkdir($directory, 0o700)) {
                throw new RuntimeException('Cannot create fixture child directory.');
            }
        }
        file_put_contents($tree . '/a.php', 'alpha');
        $measurement = new ProtectedSourceMeasurement();
        $digest = $measurement->measure($tree);
        $check(64 === \strlen($digest) && $digest === $measurement->measure($tree), 'deterministic measurement');
        file_put_contents($tree . '/a.php', 'bravo');
        $check($digest !== $measurement->measure($tree), 'content change detected');
        file_put_contents($tree . '/a.php', 'alpha');
        $check($digest === $measurement->measure($tree), 'content restoration');
        chmod($tree . '/a.php', 0o700);
        $check($digest !== $measurement->measure($tree), 'mode change detected');
        chmod($tree . '/a.php', 0o644);
        $digest = $measurement->measure($tree);
        mkdir($tree . '/empty');
        $check($digest !== $measurement->measure($tree), 'directory addition detected');
        rmdir($tree . '/empty');
        symlink($tree . '/a.php', $tree . '/link');
        $reject(static fn () => $measurement->measure($tree), 'symlink rejected');
        unlink($tree . '/link');
        mkdir($tree . '/.git');
        $reject(static fn () => $measurement->measure($tree), 'live checkout rejected');
        rmdir($tree . '/.git');
        $reject(static fn () => $measurement->measure($tree . '/missing'), 'missing root rejected');
        $reject(static fn () => $measurement->measure($tree . '/.'), 'noncanonical root rejected');
        $path = realpath(PHP_BINARY);
        if (false === $path || false === ($pin = hash_file('sha256', $path))) {
            throw new RuntimeException('Cannot resolve fixture executable.');
        }
        $config = SecurityConfiguration::fromJson(json_encode([
            'schema_version' => '1.0', 'required' => ['fixture'], 'providers' => [[
                'id' => 'fixture', 'version' => '1.0', 'path' => $path, 'sha256' => $pin,
                'timeout_ms' => 5000, 'output_bytes' => 4096,
            ]],
        ], JSON_THROW_ON_ERROR));
        $policy = SecurityPolicy::fromArray(['schema_version' => '1.0', 'minimum_blocking_severity' => 'high']);
        $revision = str_repeat('a', 40);
        $orchestrator = new SecurityOrchestrator();
        $adapter = static fn (string $code): SecurityProviderAdapter => new class ($code) implements SecurityProviderAdapter {
            public function __construct(private string $code)
            {
            }

            public function id(): string
            {
                return 'fixture';
            }

            public function arguments(): array
            {
                return ['-n', '-r', $this->code];
            }

            public function normalize(BoundedResult $result): array
            {
                if (0 !== $result->exitCode || '' !== $result->stderr || '[]' !== $result->stdout) {
                    throw new RuntimeException('Unexpected fixture output.');
                }

                return [];
            }
        };
        $run = $orchestrator->runMeasured($config, $policy, $tree, $revision, $digest, false, [$adapter('echo "[]";')]);
        $check(true === $run['decision']['passed'], 'measured run passes');
        $reject(static fn () => $orchestrator->runMeasured($config, $policy, $tree, $revision, str_repeat('0', 64), false, []), 'wrong expected measurement rejected');
        $reject(static fn () => $orchestrator->runMeasured($config, $policy, $tree, $revision, $digest, false, [$adapter('file_put_contents("a.php", "mutated"); echo "[]";')]), 'source modification during scan rejected');
        file_put_contents($tree . '/a.php', 'alpha');
        $check($digest === $measurement->measure($tree), 'source restored after mutation fixture');
        $keys = sodium_crypto_sign_keypair();
        $secret = sodium_crypto_sign_secretkey($keys);
        $public = sodium_crypto_sign_publickey($keys);
        $signature = EvidenceSignature::sign($run['evidence'], $secret);
        EvidenceSignature::verify($run['evidence'], $signature, $public);
        $check(128 === \strlen($signature), 'Ed25519 signature verified');
        $check($run['decision'] === SecurityEvidence::verify($run['evidence'], $run['sha256'], $config, $policy, $revision, $digest, false, $run['run_id']), 'signed evidence independently recomputed');
        $reject(static fn () => EvidenceSignature::verify($run['evidence'] . ' ', $signature, $public), 'tampered evidence rejected');
        $otherPublic = sodium_crypto_sign_publickey(sodium_crypto_sign_keypair());
        $reject(static fn () => EvidenceSignature::verify($run['evidence'], $signature, $otherPublic), 'wrong signing key rejected');
        $reject(static fn () => EvidenceSignature::verify($run['evidence'], 'bad', $public), 'malformed signature rejected');
        $reject(static fn () => EvidenceSignature::sign($run['evidence'], 'bad'), 'malformed secret key rejected');
        $guard = new EvidenceReplayGuard();
        $guard->consume($replay, $run['run_id']);
        $check(is_file($replay . '/' . $run['run_id']), 'verified run consumed');
        $reject(static fn () => $guard->consume($replay, $run['run_id']), 'second consumption rejected');
        $reject(static fn () => $guard->consume($replay, '../escape'), 'invalid replay identifier rejected');
        $artifact = $root . '/approved';
        $payload = "#!/bin/sh\nprintf 'approved'\n";
        file_put_contents($artifact, $payload);
        $artifactPin = hash('sha256', $payload);
        $installer = new ProtectedToolStore();
        $installed = $installer->install($store, $artifact, $artifactPin);
        $check($store . '/' . $artifactPin === $installed && $payload === file_get_contents($installed), 'approved artifact published');
        $check($installed === $installer->install($store, $artifact, $artifactPin), 'idempotent installation');
        $result = new PinnedProviderExecutor()->execute($installed, $artifactPin, [], $tree, [], 5000, 4096);
        $check($result instanceof BoundedResult && ExecutionOutcome::Completed === $result->outcome && 0 === $result->exitCode && 'approved' === $result->stdout, 'published tool admitted and executed');
        $reject(static fn () => $installer->install($store, $artifact, str_repeat('0', 64)), 'wrong artifact digest rejected');
        chmod($store, 0o755);
        $reject(static fn () => $installer->install($store, $artifact, $artifactPin), 'unprotected store rejected');
        chmod($store, 0o700);
        unlink($installed);
        symlink($artifact, $installed);
        $reject(static fn () => $installer->install($store, $artifact, $artifactPin), 'destination symlink rejected');
        $check(is_link($installed), 'existing destination not overwritten');
        $check([] === glob($store . '/.stage-*'), 'staging files removed');
        fwrite(STDOUT, \sprintf("Security closure preflight: %d checks passed (%s).\n", $checks, PHP_VERSION));
    } finally {
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($iterator as $file) {
            if ($file->isDir() && ! $file->isLink()) {
                rmdir($file->getPathname());
            } else {
                unlink($file->getPathname());
            }
        }
        rmdir($root);
    }
})();
