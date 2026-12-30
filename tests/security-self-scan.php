<?php

declare(strict_types=1);

/**
 * Security gate of this repository (Spec §24): runs `kcode security:scan` on the devkit's own committed
 * tree with the six providers required and a policy under which a finding of severity low or higher
 * blocks, stricter than the medium the specification asks for. The configuration names the given
 * executables and pins each by the SHA-256 it has now; CI installs Gitleaks and Semgrep from downloads
 * it checks against pinned digests first.
 *
 * Usage: php tests/security-self-scan.php [--composer=<file>] [--psalm=<file>] [--gitleaks=<file>] [--semgrep=<file>]
 *            [--kcode=<launcher>] [--report=<directory>]
 *
 * Psalm defaults to the one in vendor/, the other tools to the ones on the PATH; a tool that is not there leaves the
 * gate incomplete. The launcher defaults to bin/kcode. With --report the configuration (security-config.json), the policy
 * (security-policy.json), the evidence JSON (security-evidence.json) and the SARIF report (security.sarif)
 * are written to that directory, so that `kcode security:release` can check the evidence against them.
 * The exit status is the scan's: 0 passed, 1 failed, 2 incomplete.
 */

use KaririCode\Devkit\Core\DirectoryTree;

require __DIR__ . '/../vendor/autoload.php';

(static function (array $argv): never {
    $options = [];
    foreach (array_slice($argv, 1) as $argument) {
        if (1 === preg_match('/\A--(composer|psalm|gitleaks|semgrep|kcode|report)=(.+)\z/s', $argument, $match)) {
            $options[$match[1]] = $match[2];
        }
    }
    $usage = static function (): never {
        fwrite(STDERR, "Usage: php tests/security-self-scan.php [--composer=<file>] [--psalm=<file>] [--gitleaks=<file>] [--semgrep=<file>] [--kcode=<launcher>] [--report=<directory>] (Linux)\n");
        exit(2);
    };
    $path = static fn(string $file): string => realpath($file) ?: $usage();
    if ('Linux' !== PHP_OS_FAMILY || count($options) !== count($argv) - 1) {
        $usage();
    }
    $installed = static function (string $name): string {
        foreach (explode(PATH_SEPARATOR, (string) getenv('PATH')) as $directory) {
            $file = realpath($directory . '/' . $name);
            if (false !== $file && is_file($file) && is_executable($file)) {
                return $file;
            }
        }
        fwrite(STDERR, "The security gate is incomplete: {$name} is not on the PATH. Name it with --{$name}=<file>.\n");
        exit(2);
    };
    $tools = [];
    foreach (['composer', 'psalm', 'gitleaks', 'semgrep'] as $name) {
        $tools[$name] = match (true) {
            isset($options[$name]) => $path($options[$name]),
            'psalm' === $name => $path(__DIR__ . '/../vendor/vimeo/psalm/psalm'),
            default => $installed($name),
        };
    }
    $launcher = $path($options['kcode'] ?? __DIR__ . '/../bin/kcode');
    $report = isset($options['report']) ? $path($options['report']) : null;
    $root = dirname(__DIR__);
    $sandbox = sys_get_temp_dir() . '/kcode-self-scan-' . bin2hex(random_bytes(8));
    if (! mkdir($sandbox . '/home', 0o700, true)) {
        fwrite(STDERR, "Cannot create the sandbox.\n");
        exit(2);
    }
    register_shutdown_function(static fn() => DirectoryTree::remove($sandbox));

    $run = static function (string ...$command) use ($root, $sandbox): string {
        $process = proc_open(array_values($command), [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $root, ['PATH' => dirname(PHP_BINARY) . ':/usr/bin:/bin', 'HOME' => $sandbox . '/home']);
        if (! is_resource($process)) {
            fwrite(STDERR, 'Cannot run ' . $command[0] . ".\n");
            exit(2);
        }
        $output = (stream_get_contents($pipes[1]) ?: '') . (stream_get_contents($pipes[2]) ?: '');
        if (0 !== proc_close($process)) {
            fwrite(STDERR, 'Failed: ' . implode(' ', $command) . "\n" . $output);
            exit(2);
        }

        return $output;
    };
    $version = static function (string $pattern, string ...$command) use ($run): string {
        if ('' === $pattern || 1 !== preg_match($pattern, $run(...$command), $match)) {
            fwrite(STDERR, 'Cannot read the version of ' . $command[0] . ".\n");
            exit(2);
        }

        return $match[1];
    };
    $versions = [
        'composer' => $version('/^Composer version (\d+\.\d+\.\d+)\b/m', PHP_BINARY, $tools['composer'], '--version', '--no-ansi'),
        'psalm' => $version('/^Psalm (\d+\.\d+\.\d+)@/m', PHP_BINARY, $tools['psalm'], '--version'),
        'gitleaks' => $version('/^v?(\d+\.\d+\.\d+)$/m', $tools['gitleaks'], 'version'),
        'semgrep' => $version('/^(\d+\.\d+\.\d+)$/m', $tools['semgrep'], '--version'),
    ];
    $providers = ['composer-audit' => 'composer', 'composer-audit-toolchain' => 'composer', 'gitleaks' => 'gitleaks', 'psalm-taint' => 'psalm', 'semgrep' => 'semgrep', 'semgrep-config' => 'semgrep'];
    $entries = [];
    foreach ($providers as $id => $tool) {
        $entries[] = [
            'id' => $id, 'version' => $versions[$tool], 'path' => $tools[$tool],
            'sha256' => hash_file('sha256', $tools[$tool]), 'timeout_ms' => 300_000, 'output_bytes' => 16_777_216,
        ];
    }
    $configuration = json_encode(['schema_version' => '1.0', 'required' => array_keys($providers), 'providers' => $entries], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    $policy = '{"minimum_blocking_severity":"low","schema_version":"1.0"}';
    $documents = $report ?? $sandbox;
    file_put_contents($documents . '/security-config.json', $configuration);
    file_put_contents($documents . '/security-policy.json', $policy);

    if ('' !== trim($run('git', 'status', '--porcelain'))) {
        fwrite(STDERR, "The checkout has uncommitted changes; the gate scans a clean checkout only.\n");
        exit(2);
    }
    $revision = trim($run('git', 'rev-parse', 'HEAD'));
    $archive = $sandbox . '/source.tar';
    $run('git', 'archive', '--format=tar', '--output=' . $archive, 'HEAD');

    $command = [
        PHP_BINARY, $launcher, '--no-docker', 'security:scan',
        '--config=' . $documents . '/security-config.json', '--config-sha256=' . hash('sha256', $configuration),
        '--policy=' . $documents . '/security-policy.json', '--policy-sha256=' . hash('sha256', $policy),
        '--revision=' . $revision, '--source-sha256=' . (hash_file('sha256', $archive) ?: $usage()), '--state=clean',
    ];
    if (null !== $report) {
        $command[] = '--json=' . $report . '/security-evidence.json';
        $command[] = '--sarif=' . $report . '/security.sarif';
    }
    $process = proc_open($command, [], $pipes, $root);
    exit(is_resource($process) ? proc_close($process) : 2);
})($argv);
