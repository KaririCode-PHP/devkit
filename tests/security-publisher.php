<?php

declare(strict_types=1);

use KaririCode\Devkit\Security\BoundedResult;
use KaririCode\Devkit\Security\ExecutionOutcome;
use KaririCode\Devkit\Security\PinnedProviderExecutor;
use KaririCode\Devkit\Security\PublishedToolProvisioner;
use KaririCode\Devkit\Security\PublisherManifest;
use KaririCode\Devkit\Security\SecurityConfiguration;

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
            throw new RuntimeException('Publisher regression failed: ' . $label);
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
    $root = sys_get_temp_dir() . '/kcode-publisher-' . bin2hex(random_bytes(16));
    if (! mkdir($root, 0o700)) {
        throw new RuntimeException('Cannot create publisher fixture.');
    }
    $store = $root . '/store';
    $artifact = $root . '/artifact';

    try {
        mkdir($store, 0o700);
        $bytes = "#!/bin/sh\nprintf 'approved'\n";
        file_put_contents($artifact, $bytes);
        $digest = hash('sha256', $bytes);
        $entry = ['id' => 'fixture', 'version' => '1.0', 'path' => $store . '/' . $digest, 'sha256' => $digest, 'timeout_ms' => 5000, 'output_bytes' => 1024];
        $config = static fn (array $provider): SecurityConfiguration => SecurityConfiguration::fromJson(json_encode([
            'schema_version' => '1.0', 'required' => [$provider['id']], 'providers' => [$provider],
        ], JSON_THROW_ON_ERROR));
        $configuration = $config($entry);
        $keys = sodium_crypto_sign_keypair();
        $public = sodium_crypto_sign_publickey($keys);
        $secret = sodium_crypto_sign_secretkey($keys);
        $arch = php_uname('m');
        $sign = static fn (string $payload): string => bin2hex(sodium_crypto_sign_detached($payload, $secret));
        $payload = PublisherManifest::payload('vendor', 'fixture', '1.0', $arch, $digest);
        $signature = $sign($payload);
        $check($payload === PublisherManifest::payload('vendor', 'fixture', '1.0', $arch, $digest), 'deterministic publisher payload');
        $provisioner = new PublishedToolProvisioner();
        $install = static fn (string $sig, string $publisher = 'vendor', ?string $key = null): string => $provisioner->install($configuration, 'fixture', $publisher, $key ?? $public, $sig, $store, $artifact);
        $reject(static fn () => $install($signature, 'other'), 'publisher substitution rejected');
        $reject(static fn () => $install($signature, key: sodium_crypto_sign_publickey(sodium_crypto_sign_keypair())), 'wrong publisher key rejected');
        $reject(static fn () => $install($sign(PublisherManifest::payload('vendor', 'other', '1.0', $arch, $digest))), 'provider substitution rejected');
        $reject(static fn () => $install($sign(PublisherManifest::payload('vendor', 'fixture', '2.0', $arch, $digest))), 'version substitution rejected');
        $otherArch = 'x86_64' === $arch ? 'aarch64' : 'x86_64';
        $reject(static fn () => $install($sign(PublisherManifest::payload('vendor', 'fixture', '1.0', $otherArch, $digest))), 'architecture substitution rejected');
        $reject(static fn () => $install($sign(PublisherManifest::payload('vendor', 'fixture', '1.0', $arch, str_repeat('0', 64)))), 'digest substitution rejected');
        $reject(static fn () => $install($sign($payload . ' ')), 'noncanonical payload rejected');
        $reject(static fn () => $install('bad'), 'malformed signature rejected');
        $reject(static fn () => $provisioner->install($configuration, 'unknown', 'vendor', $public, $signature, $store, $artifact), 'unapproved provider rejected');
        $reject(static fn () => $provisioner->install($config(array_replace($entry, ['path' => $store . '/other'])), 'fixture', 'vendor', $public, $signature, $store, $artifact), 'unapproved destination rejected');
        $check([] === glob($store . '/*'), 'failed signatures never publish artifact');
        file_put_contents($artifact, 'tampered');
        $reject(static fn () => $install($signature), 'modified artifact rejected despite valid signature');
        file_put_contents($artifact, $bytes);
        $installed = $install($signature);
        $check($entry['path'] === $installed && $bytes === file_get_contents($installed), 'signed approved bytes published');
        $check($installed === $install($signature), 'repeat authenticated provisioning idempotent');
        $result = new PinnedProviderExecutor()->execute($installed, $digest, [], $root, [], 5000, 1024);
        $check($result instanceof BoundedResult && ExecutionOutcome::Completed === $result->outcome && 0 === $result->exitCode && 'approved' === $result->stdout, 'installed artifact admitted and executed');
        unlink($installed);
        symlink($artifact, $installed);
        $reject(static fn () => $install($signature), 'unsafe existing destination rejected');
        $check(is_link($installed) && [] === glob($store . '/.stage-*'), 'no overwrite or leaked staging files');
        fwrite(STDOUT, sprintf("Security publisher preflight: %d checks passed (%s).\n", $checks, PHP_VERSION));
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
