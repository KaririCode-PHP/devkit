<?php

declare(strict_types=1);

use KaririCode\Devkit\Security\AuthorizedSecurityRun;
use KaririCode\Devkit\Security\BoundedResult;
use KaririCode\Devkit\Security\OwnerAuthorization;
use KaririCode\Devkit\Security\ProtectedSourceMeasurement;
use KaririCode\Devkit\Security\SecurityProviderAdapter;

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
            throw new RuntimeException('Authorization regression failed: ' . $label);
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
    $root = sys_get_temp_dir() . '/kcode-auth-' . bin2hex(random_bytes(16));
    if (! mkdir($root, 0o700)) {
        throw new RuntimeException('Cannot create authorization fixture.');
    }
    $tree = $root . '/source';
    $replay = $root . '/replay';

    try {
        mkdir($tree, 0o700);
        mkdir($replay, 0o700);
        file_put_contents($tree . '/fixture.php', 'fixture');
        $source = new ProtectedSourceMeasurement()->measure($tree);
        $revision = str_repeat('a', 40);
        $path = realpath(PHP_BINARY);
        if (false === $path || false === ($pin = hash_file('sha256', $path))) {
            throw new RuntimeException('Cannot resolve fixture executable.');
        }
        $configuration = json_encode([
            'schema_version' => '1.0', 'required' => ['fixture'], 'providers' => [[
                'id' => 'fixture', 'version' => '1.0', 'path' => $path, 'sha256' => $pin,
                'timeout_ms' => 5000, 'output_bytes' => 4096,
            ]],
        ], JSON_THROW_ON_ERROR);
        $policy = '{"minimum_blocking_severity":"high","schema_version":"1.0"}';
        $owner = sodium_crypto_sign_keypair();
        $signer = sodium_crypto_sign_keypair();
        $ownerPublic = sodium_crypto_sign_publickey($owner);
        $signerPublic = sodium_crypto_sign_publickey($signer);
        $signerSecret = sodium_crypto_sign_secretkey($signer);
        $payload = OwnerAuthorization::payload($revision, $source, $configuration, $policy, $signerPublic);
        $signature = bin2hex(sodium_crypto_sign_detached($payload, sodium_crypto_sign_secretkey($owner)));
        $authorization = OwnerAuthorization::verify($revision, $source, $configuration, $policy, $signerPublic, $signature, $ownerPublic);
        $check($authorization->sourceDigest === $source && $authorization->revision === $revision, 'owner signature binds source and revision');
        $reject(static fn () => OwnerAuthorization::verify(str_repeat('b', 40), $source, $configuration, $policy, $signerPublic, $signature, $ownerPublic), 'revision substitution denied');
        $reject(static fn () => OwnerAuthorization::verify($revision, str_repeat('b', 64), $configuration, $policy, $signerPublic, $signature, $ownerPublic), 'source substitution denied');
        $reject(static fn () => OwnerAuthorization::verify($revision, $source, $configuration . ' ', $policy, $signerPublic, $signature, $ownerPublic), 'configuration substitution denied');
        $reject(static fn () => OwnerAuthorization::verify($revision, $source, $configuration, str_replace('high', 'critical', $policy), $signerPublic, $signature, $ownerPublic), 'policy substitution denied');
        $reject(static fn () => OwnerAuthorization::verify($revision, $source, $configuration, $policy, $signerPublic, $signature, sodium_crypto_sign_publickey(sodium_crypto_sign_keypair())), 'wrong owner key denied');
        $reject(static fn () => OwnerAuthorization::verify($revision, $source, $configuration, $policy, $ownerPublic, $signature, $ownerPublic), 'owner and signer keys must differ');
        $reject(static fn () => OwnerAuthorization::verify($revision, $source, $configuration, $policy, sodium_crypto_sign_publickey(sodium_crypto_sign_keypair()), $signature, $ownerPublic), 'signer substitution denied');
        $adapter = new class () implements SecurityProviderAdapter {
            public function id(): string
            {
                return 'fixture';
            }

            public function arguments(): array
            {
                return ['-n', '-r', 'echo "[]";'];
            }

            public function normalize(BoundedResult $result): array
            {
                if (0 !== $result->exitCode || '' !== $result->stderr || '[]' !== $result->stdout) {
                    throw new RuntimeException('Invalid fixture output.');
                }

                return [];
            }
        };
        $engine = new AuthorizedSecurityRun();
        $reject(static fn () => $engine->execute($authorization, $tree, [$adapter], sodium_crypto_sign_secretkey($owner)), 'wrong signing key rejected');
        $run = $engine->execute($authorization, $tree, [$adapter], $signerSecret);
        $check($run['decision']['passed'], 'measured authorized run passes');
        $reject(static fn () => $engine->accept($authorization, $run['evidence'] . ' ', $run['signature'], $run['run_id'], $replay), 'changed signed evidence rejected');
        $reject(static fn () => $engine->accept($authorization, $run['evidence'], $run['signature'], str_repeat('0', 32), $replay), 'unexpected run rejected');
        $check([] === glob($replay . '/*'), 'invalid evidence does not consume run');
        $check($engine->accept($authorization, $run['evidence'], $run['signature'], $run['run_id'], $replay)['passed'], 'authorized evidence accepted');
        $reject(static fn () => $engine->accept($authorization, $run['evidence'], $run['signature'], $run['run_id'], $replay), 'replayed evidence rejected');
        $failed = $engine->execute($authorization, $tree, [], $signerSecret);
        $check(! $engine->accept($authorization, $failed['evidence'], $failed['signature'], $failed['run_id'], $replay)['passed'], 'authentic failed evidence stays failed');
        $reject(static fn () => $engine->accept($authorization, $failed['evidence'], $failed['signature'], $failed['run_id'], $replay), 'failed run also consumed');
        file_put_contents($tree . '/fixture.php', 'changed');
        $reject(static fn () => $engine->execute($authorization, $tree, [$adapter], $signerSecret), 'unauthorized source change blocks run');
        fwrite(STDOUT, sprintf("Security authorization preflight: %d checks passed (%s).\n", $checks, PHP_VERSION));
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
