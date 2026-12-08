<?php

declare(strict_types=1);

use KaririCode\Devkit\Security\AuthorizedSecurityRun;
use KaririCode\Devkit\Security\BoundedExecutor;
use KaririCode\Devkit\Security\BoundedResult;
use KaririCode\Devkit\Security\ExecutionOutcome;
use KaririCode\Devkit\Security\GitSnapshotVerifier;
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
            throw new RuntimeException('Git snapshot regression failed: ' . $label);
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
    $root = sys_get_temp_dir() . '/kcode-git-' . bin2hex(random_bytes(16));
    if (! mkdir($root, 0o700)) {
        throw new RuntimeException('Cannot create Git fixture.');
    }
    $tree = $root . '/source';
    $replay = $root . '/replay';
    $git = static function (array $args) use ($root): string {
        $result = new BoundedExecutor()->execute(['/usr/bin/git', ...$args], $root, [
            'HOME' => $root, 'GIT_CONFIG_NOSYSTEM' => '1', 'GIT_CONFIG_GLOBAL' => '/dev/null',
            'GIT_AUTHOR_NAME' => 'Fixture', 'GIT_AUTHOR_EMAIL' => 'fixture@example.invalid',
            'GIT_COMMITTER_NAME' => 'Fixture', 'GIT_COMMITTER_EMAIL' => 'fixture@example.invalid',
        ], 5000, 1_048_576);
        if (ExecutionOutcome::Completed !== $result->outcome || 0 !== $result->exitCode) {
            throw new RuntimeException('Git fixture generation failed.');
        }

        return $result->stdout;
    };

    try {
        mkdir($tree, 0o700);
        mkdir($tree . '/a');
        mkdir($replay, 0o700);
        file_put_contents($tree . '/a/file', "a\0b\n");
        file_put_contents($tree . '/a.c', 'alpha');
        file_put_contents($tree . '/a0', '');
        file_put_contents($tree . '/run', '#!/bin/sh');
        file_put_contents($tree . '/name with space', 'fixture');
        chmod($tree . '/run', 0o755);
        $verifier = new GitSnapshotVerifier();
        foreach (['sha1', 'sha256'] as $format) {
            $repo = $root . '/' . $format;
            $git(['init', '--bare', '--object-format=' . $format, $repo]);
            $args = ['--git-dir=' . $repo, '--work-tree=' . $tree, '-c', 'core.filemode=true'];
            $git([...$args, 'add', '--all']);
            $treeId = trim($git([...$args, 'write-tree']));
            $revision = trim($git([...$args, 'commit-tree', $treeId, '-m', 'Fixture']));
            $commit = $git([...$args, 'cat-file', 'commit', $revision]);
            $verifier->assertMatches($tree, $revision, $commit);
            $check(true, $format . ' matches actual Git commit and tree');
            $reject(static fn () => $verifier->assertMatches($tree, $revision, $commit . ' '), $format . ' changed commit rejected');
            $reject(static fn () => $verifier->assertMatches($tree, str_repeat('0', strlen($revision)), $commit), $format . ' wrong revision rejected');
            file_put_contents($tree . '/a.c', 'bravo');
            $reject(static fn () => $verifier->assertMatches($tree, $revision, $commit), $format . ' changed file rejected');
            file_put_contents($tree . '/a.c', 'alpha');
            chmod($tree . '/run', 0o644);
            $reject(static fn () => $verifier->assertMatches($tree, $revision, $commit), $format . ' changed executable bit rejected');
            chmod($tree . '/run', 0o755);
            file_put_contents($tree . '/extra', 'extra');
            $reject(static fn () => $verifier->assertMatches($tree, $revision, $commit), $format . ' extra file rejected');
            unlink($tree . '/extra');
            unlink($tree . '/a0');
            $reject(static fn () => $verifier->assertMatches($tree, $revision, $commit), $format . ' missing file rejected');
            file_put_contents($tree . '/a0', '');
            symlink($tree . '/a.c', $tree . '/link');
            $reject(static fn () => $verifier->assertMatches($tree, $revision, $commit), $format . ' symlink rejected');
            unlink($tree . '/link');
            mkdir($tree . '/.git');
            $reject(static fn () => $verifier->assertMatches($tree, $revision, $commit), $format . ' Git metadata rejected');
            rmdir($tree . '/.git');
            $verifier->assertMatches($tree, $revision, $commit);
            $check(true, $format . ' restored snapshot accepted');
        }
        $path = realpath(PHP_BINARY);
        if (false === $path || false === ($pin = hash_file('sha256', $path))) {
            throw new RuntimeException('Cannot resolve fixture executable.');
        }
        $source = new ProtectedSourceMeasurement()->measure($tree);
        $configuration = json_encode([
            'schema_version' => '1.0', 'required' => ['fixture'], 'providers' => [[
                'id' => 'fixture', 'version' => '1.0', 'path' => $path, 'sha256' => $pin,
                'timeout_ms' => 5000, 'output_bytes' => 4096,
            ]],
        ], JSON_THROW_ON_ERROR);
        $policy = '{"minimum_blocking_severity":"high","schema_version":"1.0"}';
        $owner = sodium_crypto_sign_keypair();
        $signer = sodium_crypto_sign_keypair();
        $public = sodium_crypto_sign_publickey($signer);
        $secret = sodium_crypto_sign_secretkey($signer);
        $payload = OwnerAuthorization::payload($revision, $source, $configuration, $policy, $public);
        $signature = bin2hex(sodium_crypto_sign_detached($payload, sodium_crypto_sign_secretkey($owner)));
        $authorization = OwnerAuthorization::verify($revision, $source, $configuration, $policy, $public, $signature, sodium_crypto_sign_publickey($owner));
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
        $reject(static fn () => $engine->executeGitSnapshot($authorization, $tree, $commit . ' ', [$adapter], $secret), 'authorization does not waive Git identity');
        $run = $engine->executeGitSnapshot($authorization, $tree, $commit, [$adapter], $secret);
        $check($run['decision']['passed'], 'Git-bound signed run passes');
        file_put_contents($tree . '/a.c', 'changed');
        $reject(static fn () => $engine->acceptGitSnapshot($authorization, $tree, $commit, $run['evidence'], $run['signature'], $run['run_id'], $replay), 'independent verifier rejects changed snapshot');
        file_put_contents($tree . '/a.c', 'alpha');
        $check([] === glob($replay . '/*'), 'invalid snapshot does not consume evidence');
        $check($engine->acceptGitSnapshot($authorization, $tree, $commit, $run['evidence'], $run['signature'], $run['run_id'], $replay)['passed'], 'independent Git-bound acceptance');
        $reject(static fn () => $engine->acceptGitSnapshot($authorization, $tree, $commit, $run['evidence'], $run['signature'], $run['run_id'], $replay), 'Git-bound replay rejected');
        fwrite(STDOUT, sprintf("Security Git snapshot preflight: %d checks passed (%s).\n", $checks, PHP_VERSION));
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
