<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use FilesystemIterator;
use InvalidArgumentException;
use KaririCode\Devkit\Core\Devkit;
use KaririCode\Devkit\Exception\DevkitException;
use KaririCode\Devkit\Security\ComposerAuditAdapter;
use KaririCode\Devkit\Security\GitleaksAdapter;
use KaririCode\Devkit\Security\PsalmTaintAdapter;
use KaririCode\Devkit\Security\ScanProvider;
use KaririCode\Devkit\Security\ScanStatus;
use KaririCode\Devkit\Security\SecurityConfiguration;
use KaririCode\Devkit\Security\SecurityEvidence;
use KaririCode\Devkit\Security\SecurityOrchestrator;
use KaririCode\Devkit\Security\SecurityPolicy;
use KaririCode\Devkit\Security\SecurityReport;
use KaririCode\Devkit\Security\SemgrepAdapter;
use KaririCode\Devkit\Security\SourceScope;
use KaririCode\Devkit\Security\TrustedPolicyLoader;
use Override;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Throwable;
use UnexpectedValueException;

/**
 * One run of the configured security providers, with a readable summary, canonical evidence JSON and SARIF.
 * Everything printed is fixed text or a normalized report field: never what a tool or an exception wrote.
 */
final class SecurityScanCommand extends AbstractCommand
{
    private const string FILE = '~\A[^\x00]{1,4095}\z~';
    private const string DIGEST = '/\A[0-9a-f]{64}\z/';

    private const array REQUIRED = [
        'config' => self::FILE,
        'config-sha256' => self::DIGEST,
        'policy' => self::FILE,
        'policy-sha256' => self::DIGEST,
        'revision' => '/\A(?:[0-9a-f]{40}|[0-9a-f]{64})\z/',
        'source-sha256' => self::DIGEST,
        'state' => '/\A(?:clean|dirty)\z/',
    ];

    private const array OPTIONAL = [
        'only' => '/\A[a-z][a-z0-9-]{0,63}(?:,[a-z][a-z0-9-]{0,63}){0,15}\z/',
        'json' => self::FILE,
        'sarif' => self::FILE,
    ];

    /** Every provider this command can run, with the release its configuration must pin. */
    private const array PROVIDERS = [
        ComposerAuditAdapter::PROJECT => 'Composer, a stable 2.x release from 2.8.0',
        ComposerAuditAdapter::TOOLCHAIN => 'Composer, a stable 2.x release from 2.8.0',
        GitleaksAdapter::ID => 'Gitleaks, a stable 8.x release from 8.25.0',
        PsalmTaintAdapter::ID => 'Psalm, a stable 6.x release',
        SemgrepAdapter::ID => 'Semgrep, a stable 1.x release from 1.188.0',
    ];

    private const array INCOMPLETE = [
        'unavailable' => 'the executable was not admitted: it is missing, not a canonical protected path, or its SHA-256 differs from the configuration.',
        'timeout' => 'the tool exceeded its configured time limit.',
        'error' => 'the tool gave no admissible report: it failed, or its output was malformed, partial or over its limit.',
    ];

    #[Override]
    public function name(): string
    {
        return 'security:scan';
    }

    #[Override]
    public function description(): string
    {
        return 'Run the configured security providers and report a summary, evidence JSON and SARIF (trusted Linux host)';
    }

    #[Override]
    public function execute(Devkit $devkit, array $arguments): int
    {
        if ($this->hasFlag($arguments, '--help', '-h')) {
            $this->help();

            return 0;
        }
        $options = $this->options($arguments);
        if (null === $options) {
            $this->error('Invalid arguments; see kcode security:scan --help.');

            return 2;
        }

        try {
            $context = $devkit->context();
            $refusal = $devkit->executor()->isContainerized() ? 'security:scan runs on the trusted host only; pass --no-docker.' : $this->unwritable($options);
        } catch (DevkitException) {
            $this->error('No Composer project found: run inside a directory tree that has composer.json.');

            return 2;
        }
        if (null !== $refusal) {
            $this->error($refusal);

            return 2;
        }

        try {
            $configuration = TrustedPolicyLoader::configuration($this->document($options['config']), $options['config-sha256']);
            $policy = TrustedPolicyLoader::policy($this->document($options['policy']), $options['policy-sha256']);
        } catch (InvalidArgumentException) {
            $this->error('The configuration or the policy was not admitted: each file must exist, hold at most 64 KiB, match its SHA-256 and follow its schema.');

            return 2;
        }
        $selected = $this->selection($configuration, $options['only'] ?? null);
        if (\is_string($selected)) {
            $this->error($selected);

            return 2;
        }
        $workspace = sys_get_temp_dir() . '/kcode-scan-' . bin2hex(random_bytes(8));

        try {
            return $this->scan($options, $configuration, $policy, $selected, $context->projectRoot, new SourceScope($context->projectRoot, $context->relativeSourceDirs()), $workspace);
        } catch (Throwable) {
            $this->error('The scan could not be run; verify the project root, the temporary directory and the supplied values.');

            return 2;
        } finally {
            $this->remove($workspace);
        }
    }

    /**
     * @param array<string, string> $options
     * @param list<string> $selected
     */
    private function scan(array $options, SecurityConfiguration $configuration, SecurityPolicy $policy, array $selected, string $root, SourceScope $scope, string $workspace): int
    {
        $adapters = [];
        $artifacts = [];
        $notes = [];
        foreach ($configuration->providers as $id => $pin) {
            $required = \in_array($id, $configuration->required, true);
            if (! \in_array($id, $selected, true)) {
                $notes[$id] = $required ? 'required provider left out by --only; the result is incomplete.' : 'optional provider left out by --only.';

                continue;
            }
            // An optional tool that is not installed is left out; one that is installed has to complete like any other.
            if (! $required && ! isset($options['only']) && ! file_exists($pin['path']) && ! is_link($pin['path'])) {
                $notes[$id] = 'optional provider not run: its configured executable is not installed.';

                continue;
            }

            try {
                $adapters[$id] = $this->adapter($id, $pin['version'], $pin['sha256'], $root, $scope, $workspace);
            } catch (InvalidArgumentException) {
                $this->error(\sprintf('The configuration pins a version of %s this command does not support: %s is required.', $id, self::PROVIDERS[$id]));

                return 2;
            }
            if ($adapters[$id] instanceof ComposerAuditAdapter) {
                $artifacts[$id] = $adapters[$id]->lock();
            }
        }
        $this->prepare($workspace);
        $result = new SecurityOrchestrator()->run(
            $configuration,
            $policy,
            $root,
            $options['revision'],
            $options['source-sha256'],
            'dirty' === $options['state'],
            array_values($adapters),
            // Explicit child environment: this PHP for the launchers, system tools after it, private home directories.
            [
                'PATH' => $workspace . '/bin:/usr/bin:/bin', 'HOME' => $workspace . '/home',
                'COMPOSER_HOME' => $workspace . '/composer', 'COMPOSER_ROOT_VERSION' => '1.0.0',
            ],
        );
        $reports = SecurityEvidence::reports($result['evidence']);
        foreach ($reports as $report) {
            if (ScanStatus::Complete !== $report->status) {
                $adapter = $adapters[$report->provider] ?? null;
                $notes[$report->provider] = $adapter?->refusal() ?? self::INCOMPLETE[$report->status->value] ?? 'the scan did not complete.';
            }
        }
        $versions = array_map(static fn (array $pin): string => $pin['version'], $configuration->providers);
        $this->line(rtrim(SecurityReport::summary($reports, $result['decision'], $policy, $versions, $notes, $options['revision'], 'dirty' === $options['state'], $result['sha256'])));
        $written = (! isset($options['json']) || $this->write($options['json'], $result['evidence']))
            && (! isset($options['sarif']) || $this->write($options['sarif'], SecurityReport::sarif($reports, $artifacts, $options['revision'], $options['source-sha256'], 'dirty' === $options['state'], $result['sha256'])));
        if (! $written) {
            $this->error('A report file could not be written; the result above is not recorded.');

            return 2;
        }

        return match (SecurityReport::outcome($result['decision'])) {
            'passed' => 0,
            'failed' => 1,
            default => 2,
        };
    }

    private function adapter(string $id, string $version, string $sha256, string $root, SourceScope $scope, string $workspace): ScanProvider
    {
        return match ($id) {
            ComposerAuditAdapter::PROJECT => new ComposerAuditAdapter($version, $sha256, $root),
            ComposerAuditAdapter::TOOLCHAIN => new ComposerAuditAdapter($version, $sha256, $root, true),
            GitleaksAdapter::ID => new GitleaksAdapter($version, $sha256, $root, $workspace),
            PsalmTaintAdapter::ID => new PsalmTaintAdapter($version, $sha256, $scope, $workspace),
            SemgrepAdapter::ID => new SemgrepAdapter($version, $sha256, $scope, $workspace),
            default => throw new InvalidArgumentException('Unsupported provider.'),
        };
    }

    /**
     * @param list<string> $arguments
     * @return array<string, string>|null Every required option once and any optional one at most once, each in its format
     */
    private function options(array $arguments): ?array
    {
        $options = [];
        foreach ($arguments as $argument) {
            if (1 !== preg_match('/\A--([a-z0-9-]+)=(.*)\z/s', $argument, $match)) {
                return null;
            }
            [, $key, $value] = $match;
            $pattern = self::REQUIRED[$key] ?? self::OPTIONAL[$key] ?? null;
            if (null === $pattern || isset($options[$key]) || 1 !== preg_match($pattern, $value)) {
                return null;
            }
            $options[$key] = $value;
        }

        return [] === array_diff_key(self::REQUIRED, $options) ? $options : null;
    }

    /** @return list<string>|string Provider ids to run, or the fixed reason the selection is refused */
    private function selection(SecurityConfiguration $configuration, ?string $only): array|string
    {
        $configured = array_keys($configuration->providers);
        if ([] !== array_diff($configured, array_keys(self::PROVIDERS))) {
            return 'The configuration names a provider this command does not run. Supported: ' . implode(', ', array_keys(self::PROVIDERS)) . '.';
        }
        if (null === $only) {
            return $configured;
        }
        $selected = array_values(array_unique(explode(',', $only)));
        if ([] !== array_diff($selected, $configured)) {
            return '--only names a provider the configuration does not hold.';
        }

        return $selected;
    }

    /**
     * @param array<string, string> $options
     * @return string|null Fixed reason a report file cannot be written; null when both can
     */
    private function unwritable(array $options): ?string
    {
        foreach (['json', 'sarif'] as $name) {
            $path = $options[$name] ?? null;
            if (null !== $path && (is_dir($path) || is_link($path) || ! is_dir(\dirname($path)))) {
                return \sprintf('--%s must name a file in an existing directory, not a directory or a symbolic link.', $name);
            }
        }

        return isset($options['json'], $options['sarif']) && $options['json'] === $options['sarif'] ? '--json and --sarif must name different files.' : null;
    }

    /** Bytes of an owner document; the loader checks their size and digest. */
    private function document(string $path): string
    {
        $bytes = is_file($path) ? @file_get_contents($path, false, null, 0, 65_537) : false;
        if (false === $bytes) {
            throw new InvalidArgumentException('Unreadable owner document.');
        }

        return $bytes;
    }

    /** Private directories for this run; `php` on the tools' PATH is the PHP running this command. */
    private function prepare(string $workspace): void
    {
        foreach (['', '/bin', '/home', '/composer'] as $directory) {
            if (! @mkdir($workspace . $directory, 0o700)) {
                throw new InvalidArgumentException('Workspace cannot be created.');
            }
        }
        if (! @symlink(PHP_BINARY, $workspace . '/bin/php')) {
            throw new InvalidArgumentException('PHP runtime cannot be exposed to the tools.');
        }
    }

    /** Replaces the file in one step, so a reader never sees a partial report. */
    private function write(string $path, string $bytes): bool
    {
        $temporary = $path . '.' . bin2hex(random_bytes(6)) . '.tmp';
        if (false === @file_put_contents($temporary, $bytes) || ! @rename($temporary, $path)) {
            @unlink($temporary);

            return false;
        }

        return true;
    }

    private function remove(string $directory): void
    {
        if (! is_dir($directory) || is_link($directory)) {
            return;
        }

        try {
            $entries = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::CHILD_FIRST,
            );
            foreach ($entries as $entry) {
                /** @var SplFileInfo $entry */
                $entry->isDir() && ! $entry->isLink() ? @rmdir($entry->getPathname()) : @unlink($entry->getPathname());
            }
        } catch (UnexpectedValueException) {
            // A directory a tool left unreadable stays behind; it holds working files of the tools, no report.
        }
        @rmdir($directory);
    }

    private function help(): void
    {
        $this->line(<<<'TEXT'
            Usage: kcode [--no-docker] security:scan --config=<file> --config-sha256=<sha256> --policy=<file> --policy-sha256=<sha256>
                     --revision=<commit> --source-sha256=<sha256> --state=<clean|dirty>
                     [--only=<provider>[,<provider>...]] [--json=<file>] [--sarif=<file>]

            Runs the security providers of an owner configuration against the project and prints a summary.
            Options are given once, as --name=value. The first seven are required.

              --config          Provider configuration: which providers are required, and for each provider the
                                version, canonical executable path, SHA-256, time limit and output limit.
              --config-sha256   SHA-256 of that file, obtained apart from the project being scanned.
              --policy          Policy file: the lowest severity that blocks.
              --policy-sha256   SHA-256 of that file, obtained apart from the project being scanned.
              --revision        Source revision the evidence is bound to: 40 or 64 lowercase hexadecimal characters.
              --source-sha256   Source digest the evidence is bound to, measured by the caller.
              --state           Whether that source had uncommitted changes: clean or dirty.

              --only            Run these configured providers only. A required provider that is left out
                                makes the result incomplete.
              --json            Write the canonical evidence JSON to this file.
              --sarif           Write a SARIF 2.1.0 report to this file.

            Providers: composer-audit (composer.lock), composer-audit-toolchain (.kcode/composer.lock),
            psalm-taint and semgrep (PHP files of the declared source directories), gitleaks (project files
            outside vendor/ and .kcode/). A configured provider that is not required is left out when its
            executable is not installed; installed, it has to complete like a required one.

            Exit codes: 0 every required provider completed and no finding blocks; 1 every selected provider
            completed and findings block; 2 a provider is missing or did not complete, or the input is invalid.
            TEXT);
    }
}
