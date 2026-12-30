<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use KaririCode\Devkit\Core\Devkit;
use KaririCode\Devkit\Security\ComposerAuditAdapter;
use KaririCode\Devkit\Security\ComposerTransport;
use KaririCode\Devkit\Security\ConfigurationScope;
use KaririCode\Devkit\Security\ConfiguredProvider;
use KaririCode\Devkit\Security\ExecutionPlan;
use KaririCode\Devkit\Security\GitleaksAdapter;
use KaririCode\Devkit\Security\OwnerFile;
use KaririCode\Devkit\Security\PsalmTaintAdapter;
use KaririCode\Devkit\Security\RuleEngine;
use KaririCode\Devkit\Security\ScannedSource;
use KaririCode\Devkit\Security\ScanProvider;
use KaririCode\Devkit\Security\ScanStatus;
use KaririCode\Devkit\Security\SecurityConfiguration;
use KaririCode\Devkit\Security\SecurityOrchestrator;
use KaririCode\Devkit\Security\SecurityPolicy;
use KaririCode\Devkit\Security\SecurityReport;
use KaririCode\Devkit\Security\SemgrepAdapter;
use KaririCode\Devkit\Security\SourceScope;
use KaririCode\Devkit\Security\Workspace;
use KaririCode\Devkit\ValueObject\GitRevision;
use KaririCode\Devkit\ValueObject\Refusal;
use KaririCode\Devkit\ValueObject\Sha256;
use Override;
use Throwable;

/**
 * Runs the security providers an owner configured, and reports the scan as a readable summary, canonical evidence JSON
 * and SARIF. Everything printed is fixed text or a normalized report field: never what a tool or an exception wrote.
 *
 * @internal
 */
final class SecurityScanCommand extends AbstractSecurityScanCommand
{
    private const string FILE = '~\A[^\x00]{1,4095}\z~';

    private const array REQUIRED = [
        'config' => self::FILE,
        'config-sha256' => Sha256::PATTERN,
        'policy' => self::FILE,
        'policy-sha256' => Sha256::PATTERN,
        'revision' => GitRevision::PATTERN,
        'source-sha256' => Sha256::PATTERN,
        'state' => ScannedSource::STATE,
    ];

    private const array OPTIONAL = [
        'only' => '/\A[a-z][a-z0-9-]{0,63}(?:,[a-z][a-z0-9-]{0,63}){0,15}\z/',
        'json' => self::FILE,
        'sarif' => self::FILE,
    ];

    private const string NOT_RUN = 'The scan could not be run; verify the project root, the temporary directory and the supplied values.';

    private const array INCOMPLETE = [
        ScanStatus::Unavailable->value => 'the executable was not admitted: it is missing, not a canonical protected path, or its SHA-256 differs from the configuration.',
        ScanStatus::Timeout->value => 'the tool exceeded its configured time limit.',
        ScanStatus::Error->value => 'the tool gave no admissible report: it failed, or its output was malformed, partial or over its limit.',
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
        $admitted = $this->admit($options);
        if ($admitted instanceof Refusal) {
            $this->error($admitted->reason);

            return 2;
        }
        // refusal() has read the project context, which Devkit keeps: reading it again cannot fail.
        $context = $devkit->context();
        $workspace = Workspace::create('kcode-scan-', ['bin', 'home', 'composer']);
        if (null === $workspace) {
            $this->error(self::NOT_RUN);

            return 2;
        }

        try {
            return $this->scan($options, $admitted, new SourceScope($context->projectRoot, $context->relativeSourceDirs()), $workspace);
        } catch (Throwable) {
            $this->error(self::NOT_RUN);

            return 2;
        } finally {
            Workspace::remove($workspace);
        }
    }

    /**
     * The owner configuration and policy with the providers they select, once both are admitted and those can run;
     * otherwise why they cannot.
     *
     * @param array<string, string> $options
     */
    private function admit(array $options): AdmittedSourceScan|Refusal
    {
        $configuration = new OwnerFile($options['config'], Sha256::from($options['config-sha256']))->configuration();
        $policy = new OwnerFile($options['policy'], Sha256::from($options['policy-sha256']))->policy();
        if (! $configuration instanceof SecurityConfiguration || ! $policy instanceof SecurityPolicy) {
            return new Refusal('The configuration or the policy was not admitted: each file must exist, hold at most 64 KiB, match its SHA-256 and follow its schema.');
        }
        $only = $options['only'] ?? null;
        $refusal = $this->selection($configuration, $only);
        if ($refusal instanceof Refusal) {
            return $refusal;
        }
        $admitted = new AdmittedSourceScan($configuration, $policy, $this->omitted($configuration, $only));

        return $this->unsupported($admitted) ?? $admitted;
    }

    /**
     * Run the providers that were admitted over the source scope, from the private workspace, and report the run.
     *
     * @param array<string, string> $options
     */
    private function scan(array $options, AdmittedSourceScan $admitted, SourceScope $scope, string $workspace): int
    {
        // The launchers of the tools find the PHP that runs this command first on their path.
        if (! @symlink(PHP_BINARY, $workspace . '/bin/php')) {
            $this->error(self::NOT_RUN);

            return 2;
        }
        $configuration = $admitted->configuration;
        $adapters = array_map(fn(ConfiguredProvider $provider): ScanProvider => $this->adapter($provider, $scope, $workspace), $admitted->providers());
        $scan = new SecurityOrchestrator()->run(
            $configuration,
            $admitted->policy,
            ScannedSource::declared(GitRevision::from($options['revision']), Sha256::from($options['source-sha256']), $options['state']),
            new ExecutionPlan(
                $scope->root,
                array_values($adapters),
                // Explicit child environment: system tools after the link to this PHP, private home directories.
                [
                    'PATH' => $workspace . '/bin:/usr/bin:/bin', 'HOME' => $workspace . '/home',
                    'COMPOSER_HOME' => $workspace . '/composer', 'COMPOSER_ROOT_VERSION' => '1.0.0',
                ],
            ),
        );
        $notes = $admitted->omitted;
        foreach ($scan->reports as $report) {
            if (ScanStatus::Complete !== $report->status) {
                $adapter = $adapters[$report->provider] ?? null;
                $notes[$report->provider] = $this->providerRefusal($configuration, $adapter) ?? self::INCOMPLETE[$report->status->value] ?? 'the scan did not complete.';
            }
        }
        $versions = array_map(static fn(ConfiguredProvider $provider): string => $provider->version->text, $configuration->providers);
        $this->line(rtrim(SecurityReport::summary($scan, $admitted->policy, $versions, $notes)));

        return $this->record($options, $scan, $this->artifacts($adapters));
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
        foreach ($configuration->providers as $id => $provider) {
            $required = \in_array($id, $configuration->required, true);
            if (! \in_array($id, $selected, true)) {
                $notes[$id] = $required ? 'required provider left out by --only; the result is incomplete.' : 'optional provider left out by --only.';
            } elseif (! $required && null === $only && ! file_exists($provider->pin->path) && ! is_link($provider->pin->path)) {
                // An optional tool that is not installed is left out; one that is installed has to complete like any other.
                $notes[$id] = 'optional provider not run: its configured executable is not installed.';
            }
        }

        return $notes;
    }

    private function adapter(ConfiguredProvider $provider, SourceScope $scope, string $workspace): ScanProvider
    {
        $version = $provider->version->text;
        $sha256 = $provider->pin->sha256;

        return match (SupportedProvider::from($provider->id)) {
            SupportedProvider::ProjectAudit => new ComposerAuditAdapter($version, $sha256, $scope->root),
            SupportedProvider::ToolchainAudit => new ComposerAuditAdapter($version, $sha256, $scope->root, toolchain: true),
            SupportedProvider::Gitleaks => new GitleaksAdapter($version, $sha256, $scope->root, $workspace),
            SupportedProvider::PsalmTaint => new PsalmTaintAdapter($version, $sha256, $scope, $workspace),
            SupportedProvider::Semgrep => new SemgrepAdapter($version, $sha256, $scope, $workspace),
            SupportedProvider::SemgrepConfiguration => new SemgrepAdapter($version, $sha256, new ConfigurationScope($scope->root), $workspace),
            SupportedProvider::OpenGrep => new SemgrepAdapter($version, $sha256, $scope, $workspace, RuleEngine::OpenGrep),
            SupportedProvider::OpenGrepConfiguration => new SemgrepAdapter($version, $sha256, new ConfigurationScope($scope->root), $workspace, RuleEngine::OpenGrep),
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

    /** Why the providers that the configuration and --only select cannot run; null when they can. */
    private function selection(SecurityConfiguration $configuration, ?string $only): ?Refusal
    {
        $configured = array_keys($configuration->providers);
        if (array_any($configured, static fn(string $id): bool => ! SupportedProvider::tryFrom($id) instanceof SupportedProvider)) {
            return new Refusal('The configuration names a provider this command does not run. Supported: ' . implode(', ', array_map(static fn(SupportedProvider $provider): string => $provider->value, SupportedProvider::cases())) . '.');
        }

        return null !== $only && [] !== array_diff(explode(',', $only), $configured) ? new Refusal('--only names a provider the configuration does not hold.') : null;
    }

    /** Why a provider that runs cannot: the configuration pins a version this command does not support; null when it can. */
    private function unsupported(AdmittedSourceScan $admitted): ?Refusal
    {
        foreach ($admitted->providers() as $id => $provider) {
            $supported = SupportedProvider::from($id);
            if (! $supported->supports($provider->version->text)) {
                return new Refusal(\sprintf('The configuration pins a version of %s this command does not support: %s is required.', $id, $supported->requirement()));
            }
        }

        return null;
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
