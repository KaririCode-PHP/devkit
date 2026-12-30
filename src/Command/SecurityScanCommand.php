<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use InvalidArgumentException;
use KaririCode\Devkit\Core\Devkit;
use KaririCode\Devkit\Exception\ScanWorkspaceException;
use KaririCode\Devkit\Exception\UnreadableScanDocumentException;
use KaririCode\Devkit\Exception\UnsupportedScanProviderException;
use KaririCode\Devkit\Security\ComposerAuditAdapter;
use KaririCode\Devkit\Security\ComposerTransport;
use KaririCode\Devkit\Security\ConfigurationScope;
use KaririCode\Devkit\Security\DocumentFile;
use KaririCode\Devkit\Security\ExecutionPlan;
use KaririCode\Devkit\Security\GitleaksAdapter;
use KaririCode\Devkit\Security\PsalmTaintAdapter;
use KaririCode\Devkit\Security\RuleEngine;
use KaririCode\Devkit\Security\ScannedSource;
use KaririCode\Devkit\Security\ScanProvider;
use KaririCode\Devkit\Security\ScanResult;
use KaririCode\Devkit\Security\ScanStatus;
use KaririCode\Devkit\Security\SecurityConfiguration;
use KaririCode\Devkit\Security\SecurityEvidence;
use KaririCode\Devkit\Security\SecurityOrchestrator;
use KaririCode\Devkit\Security\SecurityPolicy;
use KaririCode\Devkit\Security\SecurityReport;
use KaririCode\Devkit\Security\SemgrepAdapter;
use KaririCode\Devkit\Security\SourceScope;
use KaririCode\Devkit\Security\TrustedPolicyLoader;
use KaririCode\Devkit\Security\Workspace;
use Override;
use Throwable;

/**
 * One run of the configured security providers, with a readable summary, canonical evidence JSON and SARIF.
 * Everything printed is fixed text or a normalized report field: never what a tool or an exception wrote.
 *
 * @internal
 */
final class SecurityScanCommand extends AbstractSecurityScanCommand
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
        SemgrepAdapter::CONFIGURATION => 'Semgrep, a stable 1.x release from 1.188.0',
        'opengrep' => 'OpenGrep 2.2.0',
        'opengrep-config' => 'OpenGrep 2.2.0',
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
        $options = $this->parse($arguments, self::REQUIRED, self::OPTIONAL);
        if (null === $options) {
            $this->error('Invalid arguments; see kcode security:scan --help.');

            return 2;
        }
        $refusal = $this->refusal($devkit, $options);
        if (null !== $refusal) {
            $this->error($refusal);

            return 2;
        }
        $documents = $this->admit($options);
        if (\is_string($documents)) {
            $this->error($documents);

            return 2;
        }
        // refusal() has read the project context, which Devkit keeps: reading it again cannot fail.
        $context = $devkit->context();
        $workspace = sys_get_temp_dir() . '/kcode-scan-' . bin2hex(random_bytes(8));

        try {
            return $this->scan($options, $documents, new SourceScope($context->projectRoot, $context->relativeSourceDirs()), $workspace);
        } catch (Throwable) {
            $this->error('The scan could not be run; verify the project root, the temporary directory and the supplied values.');

            return 2;
        } finally {
            Workspace::remove($workspace);
        }
    }

    /**
     * The owner configuration and policy, once both are admitted and the providers they select can run;
     * otherwise the fixed reason they cannot.
     *
     * @param array<string, string> $options
     * @return array{SecurityConfiguration, SecurityPolicy}|string
     */
    private function admit(array $options): array|string
    {
        try {
            $configuration = TrustedPolicyLoader::configuration($this->document($options['config']), $options['config-sha256']);
            $policy = TrustedPolicyLoader::policy($this->document($options['policy']), $options['policy-sha256']);
        } catch (InvalidArgumentException) {
            return 'The configuration or the policy was not admitted: each file must exist, hold at most 64 KiB, match its SHA-256 and follow its schema.';
        }

        return $this->selection($configuration, $options['only'] ?? null) ?? [$configuration, $policy];
    }

    /**
     * Run the providers the owner configuration selects over the source scope, from the private workspace, and
     * report the run.
     *
     * @param array<string, string> $options
     * @param array{SecurityConfiguration, SecurityPolicy} $documents The owner configuration and policy
     */
    private function scan(array $options, array $documents, SourceScope $scope, string $workspace): int
    {
        [$configuration, $policy] = $documents;
        $notes = $this->omitted($configuration, $options['only'] ?? null);
        $adapters = $this->adapters($configuration, $notes, $scope, $workspace);
        if (null === $adapters) {
            return 2;
        }
        $this->prepare($workspace);
        $source = new ScannedSource($options['revision'], $options['source-sha256'], 'dirty' === $options['state']);
        $result = new SecurityOrchestrator()->run(
            $configuration,
            $policy,
            $source,
            new ExecutionPlan(
                $scope->root,
                array_values($adapters),
                // Explicit child environment: this PHP for the launchers, system tools after it, private home directories.
                [
                    'PATH' => $workspace . '/bin:/usr/bin:/bin', 'HOME' => $workspace . '/home',
                    'COMPOSER_HOME' => $workspace . '/composer', 'COMPOSER_ROOT_VERSION' => '1.0.0',
                ],
            ),
        );
        $scan = new ScanResult(SecurityEvidence::reports($result['evidence']), $result['decision'], $source, $result['sha256']);
        foreach ($scan->reports as $report) {
            if (ScanStatus::Complete !== $report->status) {
                $adapter = $adapters[$report->provider] ?? null;
                $notes[$report->provider] = $this->providerRefusal($configuration, $adapter) ?? self::INCOMPLETE[$report->status->value] ?? 'the scan did not complete.';
            }
        }
        $versions = array_map(static fn(array $pin): string => $pin['version'], $configuration->providers);
        $this->line(rtrim(SecurityReport::summary($scan, $policy, $versions, $notes)));

        return $this->record($options, $result['evidence'], $scan, $this->artifacts($adapters));
    }

    private function providerRefusal(SecurityConfiguration $configuration, ?ScanProvider $adapter): ?string
    {
        if ($adapter instanceof ComposerAuditAdapter && $configuration->composerTransport instanceof ComposerTransport) {
            return $adapter->governedTransportRefusal();
        }

        return $adapter?->refusal();
    }

    /**
     * Why each configured provider is left out of the run, by provider id: --only leaves it out, or it is
     * optional and its executable is not installed.
     *
     * @return array<string, string>
     */
    private function omitted(SecurityConfiguration $configuration, ?string $only): array
    {
        $selected = null === $only ? array_keys($configuration->providers) : explode(',', $only);
        $notes = [];
        foreach ($configuration->providers as $id => $pin) {
            $required = \in_array($id, $configuration->required, true);
            if (! \in_array($id, $selected, true)) {
                $notes[$id] = $required ? 'required provider left out by --only; the result is incomplete.' : 'optional provider left out by --only.';
            } elseif (! $required && null === $only && ! file_exists($pin['path']) && ! is_link($pin['path'])) {
                // An optional tool that is not installed is left out; one that is installed has to complete like any other.
                $notes[$id] = 'optional provider not run: its configured executable is not installed.';
            }
        }

        return $notes;
    }

    /**
     * The adapter of each provider the run executes, by provider id, in the order of the configuration; null
     * once the refusal of a provider version this command does not support is printed.
     *
     * @param array<string, string> $omitted Why each provider left out of the run is left out, by provider id
     * @return array<string, ScanProvider>|null
     */
    private function adapters(SecurityConfiguration $configuration, array $omitted, SourceScope $scope, string $workspace): ?array
    {
        $adapters = [];
        foreach (array_diff_key($configuration->providers, $omitted) as $id => $pin) {
            try {
                $adapters[$id] = $this->adapter($id, $pin, $scope, $workspace);
            } catch (InvalidArgumentException) {
                $this->error(\sprintf('The configuration pins a version of %s this command does not support: %s is required.', $id, self::PROVIDERS[$id]));

                return null;
            }
        }

        return $adapters;
    }

    /** @param array{version: string, path: string, sha256: string, timeout_ms: int, output_bytes: int} $pin */
    private function adapter(string $id, array $pin, SourceScope $scope, string $workspace): ScanProvider
    {
        return match ($id) {
            ComposerAuditAdapter::PROJECT => new ComposerAuditAdapter(
                version: $pin['version'],
                sha256: $pin['sha256'],
                root: $scope->root,
            ),
            ComposerAuditAdapter::TOOLCHAIN => new ComposerAuditAdapter(
                version: $pin['version'],
                sha256: $pin['sha256'],
                root: $scope->root,
                toolchain: true,
            ),
            GitleaksAdapter::ID => new GitleaksAdapter($pin['version'], $pin['sha256'], $scope->root, $workspace),
            PsalmTaintAdapter::ID => new PsalmTaintAdapter($pin['version'], $pin['sha256'], $scope, $workspace),
            SemgrepAdapter::ID => new SemgrepAdapter($pin['version'], $pin['sha256'], $scope, $workspace),
            SemgrepAdapter::CONFIGURATION => new SemgrepAdapter($pin['version'], $pin['sha256'], new ConfigurationScope($scope->root), $workspace),
            'opengrep' => new SemgrepAdapter($pin['version'], $pin['sha256'], $scope, $workspace, RuleEngine::OpenGrep),
            'opengrep-config' => new SemgrepAdapter($pin['version'], $pin['sha256'], new ConfigurationScope($scope->root), $workspace, RuleEngine::OpenGrep),
            default => throw UnsupportedScanProviderException::notSupported(),
        };
    }

    /**
     * The lock file each Composer audit reads, by provider id: the SARIF names it as the artifact of its findings.
     *
     * @param array<string, ScanProvider> $adapters
     * @return array<string, string>
     */
    private function artifacts(array $adapters): array
    {
        $artifacts = [];
        foreach ($adapters as $id => $adapter) {
            if ($adapter instanceof ComposerAuditAdapter) {
                $artifacts[$id] = $adapter->lock();
            }
        }

        return $artifacts;
    }

    /** The fixed reason the providers the configuration and --only select cannot run; null when they can. */
    private function selection(SecurityConfiguration $configuration, ?string $only): ?string
    {
        $configured = array_keys($configuration->providers);
        if ([] !== array_diff($configured, array_keys(self::PROVIDERS))) {
            return 'The configuration names a provider this command does not run. Supported: ' . implode(', ', array_keys(self::PROVIDERS)) . '.';
        }

        return null !== $only && [] !== array_diff(explode(',', $only), $configured) ? '--only names a provider the configuration does not hold.' : null;
    }

    /** Bytes of an owner document; the loader checks their digest and schema. */
    private function document(string $path): string
    {
        return DocumentFile::read($path, 65_536) ?? throw UnreadableScanDocumentException::ownerDocument();
    }

    /** Private directories for this run; `php` on the tools' PATH is the PHP running this command. */
    private function prepare(string $workspace): void
    {
        foreach (['', '/bin', '/home', '/composer'] as $directory) {
            if (! @mkdir($workspace . $directory, 0o700)) {
                throw ScanWorkspaceException::directoryUnavailable();
            }
        }
        if (! @symlink(PHP_BINARY, $workspace . '/bin/php')) {
            throw ScanWorkspaceException::phpUnavailable();
        }
    }

    #[Override]
    public function help(): void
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
            outside vendor/ and .kcode/), semgrep-config (composer.json, GitHub Actions workflows, Dockerfiles
            and PHP ini files of the project). OpenGrep 2.2.0 is an explicit alternative:
            opengrep (PHP source), opengrep-config (configuration). Nothing is substituted automatically.
            A configured provider that is not required is left out when
            its executable is not installed; installed, it has to complete like a required one.

            Exit codes: 0 every required provider completed and no finding blocks; 1 every selected provider
            completed and findings block; 2 a provider is missing or did not complete, or the input is invalid.
            TEXT);
    }
}
