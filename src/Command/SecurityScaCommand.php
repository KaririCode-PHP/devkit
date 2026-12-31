<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use KaririCode\Devkit\Core\Devkit;
use KaririCode\Devkit\Exception\ConfigurationException;
use KaririCode\Devkit\Exception\DevkitException;
use KaririCode\Devkit\Exception\UnreadableProjectFileException;
use KaririCode\Devkit\Security\ComposerAuditAdapter;
use KaririCode\Devkit\Security\ExecutionPlan;
use KaririCode\Devkit\Security\PolicyOutcome;
use KaririCode\Devkit\Security\PolicyReasonKind;
use KaririCode\Devkit\Security\ScannedSource;
use KaririCode\Devkit\Security\ScanResult;
use KaririCode\Devkit\Security\ScanStatus;
use KaririCode\Devkit\Security\SecurityConfiguration;
use KaririCode\Devkit\Security\SecurityOrchestrator;
use KaririCode\Devkit\Security\SecurityPolicy;
use KaririCode\Devkit\Security\Severity;
use KaririCode\Devkit\ValueObject\GitRevision;
use KaririCode\Devkit\ValueObject\Sha256;
use Override;
use Throwable;

/**
 * Audits the packages of the project lock or of the toolchain lock with a pinned Composer, and prints the evidence.
 * Messages are fixed text: nothing read from the tool is printed. The one exception is a refused devkit.php, whose
 * message names the setting and the type it expects, never the value.
 *
 * @internal
 */
final class SecurityScaCommand extends AbstractCommand
{
    private const array OPTIONS = [
        'composer' => SecurityConfiguration::EXECUTABLE_PATH,
        'composer-version' => '/\A[0-9][0-9.]{0,31}\z/',
        'composer-sha256' => Sha256::PATTERN,
        'composer-home' => '~\A/[^\x00]{1,4095}\z~',
        'revision' => GitRevision::PATTERN,
        'source-sha256' => Sha256::PATTERN,
        'state' => ScannedSource::STATE,
    ];

    private const int TIMEOUT_MS = 120_000;
    private const int OUTPUT_BYTES = 4_194_304;
    private const string PROJECT = 'project';
    private const string TOOLCHAIN = 'toolchain';
    private const string SCOPE = '/\A(?:' . self::PROJECT . '|' . self::TOOLCHAIN . ')\z/';

    #[Override]
    public function name(): string
    {
        return 'security:sca';
    }

    #[Override]
    public function description(): string
    {
        return 'Audit the project or toolchain lock with a pinned Composer executable (trusted Linux host)';
    }

    #[Override]
    public function supportsJson(): bool
    {
        return true;
    }

    #[Override]
    public function failed(array $arguments, int $status): int
    {
        return \in_array('--json', $arguments, true)
            ? $this->printToolReport($this->name(), 2, [], [$this->name() => 'Check could not complete. See standard error.'])
            : 2;
    }

    #[Override]
    public function execute(Devkit $devkit, array $arguments): int
    {
        $json = $this->hasFlag($arguments, '--json');
        $options = $this->options($this->passthrough($arguments, ['--json']));
        if (null === $options) {
            $this->error('Invalid arguments; see kcode security:sca --help.');

            return $this->failed($arguments, 2);
        }
        $root = '';

        try {
            $root = $devkit->context()->projectRoot;
            $refusal = $devkit->executor()->isContainerized()
                ? 'security:sca runs on the trusted host only; pass --no-docker.'
                : $this->refusal($options);
        } catch (ConfigurationException|UnreadableProjectFileException $failure) {
            $refusal = $failure->getMessage();
        } catch (DevkitException) {
            $refusal = 'No Composer project found: run inside a directory tree that has a valid composer.json.';
        }
        if (null !== $refusal) {
            $this->error($refusal);

            return $this->failed($arguments, 2);
        }
        $adapter = new ComposerAuditAdapter(
            version: $options['composer-version'],
            sha256: Sha256::from($options['composer-sha256']),
            root: $root,
            toolchain: self::TOOLCHAIN === $options['scope'],
        );
        $refusal = $adapter->refusal();
        if (null !== $refusal) {
            $this->error($refusal);

            return $this->failed($arguments, 2);
        }

        try {
            $configuration = SecurityConfiguration::fromJson(json_encode([
                'schema_version' => '1.0', 'required' => [$adapter->id()], 'providers' => [[
                    'id' => $adapter->id(), 'version' => $options['composer-version'], 'path' => $options['composer'],
                    'sha256' => $options['composer-sha256'], 'timeout_ms' => self::TIMEOUT_MS, 'output_bytes' => self::OUTPUT_BYTES,
                ]],
            ], JSON_THROW_ON_ERROR));
            $policy = new SecurityPolicy(Severity::Info);
            $scan = new SecurityOrchestrator()->run(
                $configuration,
                $policy,
                ScannedSource::declared(GitRevision::from($options['revision']), Sha256::from($options['source-sha256']), $options['state']),
                new ExecutionPlan(
                    $root,
                    [$adapter],
                    // Explicit child environment: the PHP runtime for the launcher, no git lookup of the root version.
                    ['PATH' => \dirname(PHP_BINARY), 'COMPOSER_HOME' => $options['composer-home'], 'COMPOSER_ROOT_VERSION' => '1.0.0'],
                ),
            );
        } catch (Throwable) {
            $this->error('Composer audit could not be started; verify the project root and the supplied values.');

            return $this->failed($arguments, 2);
        }

        return $this->report($scan, $json);
    }

    /**
     * Print the evidence of the audit and why it is incomplete when it is, and give its exit status: 0 no
     * finding blocks, 1 a finding blocks, 2 the audit is incomplete.
     */
    private function report(ScanResult $scan, bool $json): int
    {
        $this->line($json ? $scan->evidence : 'Composer audit: ' . $scan->decision->outcome()->value);
        foreach ($scan->decision->reasons as $reason) {
            if (PolicyReasonKind::BlockingFinding !== $reason->kind) {
                $this->error($this->explain($reason->status));
            }
        }

        return match ($scan->decision->outcome()) {
            PolicyOutcome::Passed => 0,
            PolicyOutcome::Failed => 1,
            PolicyOutcome::Incomplete => 2,
        };
    }

    /** Why the audit gave no result, by the way it ended; null when it ended well and its report is not admitted. */
    private function explain(?ScanStatus $status): string
    {
        return match ($status) {
            ScanStatus::Unavailable => 'The Composer executable was not admitted: it is missing, not a canonical protected path, or its SHA-256 differs.',
            ScanStatus::Timeout => 'Composer audit timed out.',
            ScanStatus::Error => 'Composer audit gave no admissible report: check advisory access, the lock file and the declared Composer version.',
            default => 'Composer audit is incomplete.',
        };
    }

    /**
     * @param list<string> $arguments
     * @return array<string, string>|null Every required option exactly once, in its declared format; scope defaults to project
     */
    private function options(array $arguments): ?array
    {
        $options = [];
        foreach ($arguments as $argument) {
            if (1 !== preg_match('/\A--([a-z0-9-]+)=(.*)\z/s', $argument, $match)) {
                return null;
            }
            [, $key, $value] = $match;
            $pattern = 'scope' === $key ? self::SCOPE : (self::OPTIONS[$key] ?? null);
            if (null === $pattern || isset($options[$key]) || 1 !== preg_match($pattern, $value)) {
                return null;
            }
            $options[$key] = $value;
        }
        $options['scope'] ??= self::PROJECT;

        return \count($options) === \count(self::OPTIONS) + 1 ? $options : null;
    }

    /** @param array<string, string> $options */
    private function refusal(array $options): ?string
    {
        if (! ComposerAuditAdapter::supports($options['composer-version'])) {
            return 'Unsupported Composer version: a stable 2.x release, 2.8.0 or newer, is required.';
        }
        $home = $options['composer-home'];
        if (realpath($home) !== $home || ! is_dir($home)) {
            return 'The Composer home must be an existing directory given by its canonical path.';
        }
        foreach (['config.json', 'auth.json', 'composer.json'] as $name) {
            if (file_exists($home . '/' . $name) || is_link($home . '/' . $name)) {
                return 'The Composer home must not contain config.json, auth.json or composer.json.';
            }
        }

        return null;
    }

    #[Override]
    public function help(): void
    {
        $this->line(<<<'TEXT'
            Usage: kcode [--no-docker] security:sca --composer=<path> --composer-version=<x.y.z> --composer-sha256=<sha256>
                     --composer-home=<dir> --revision=<commit> --source-sha256=<sha256> --state=<clean|dirty>
                     [--scope=<project|toolchain>] [--json]

            Audits a Composer lock with an independently approved Composer executable and prints canonical evidence with --json.
            Every option except --scope is required. Each is given once, as --name=value.

              --scope             project (default): composer.lock, reported by the composer-audit provider.
                                  toolchain: .kcode/composer.lock, the resolved DevKit toolchain lock, reported
                                  by the composer-audit-toolchain provider.

              --composer          Canonical absolute path of the Composer executable (no symbolic link).
              --composer-version  Its version: a stable 2.x release, 2.8.0 or newer.
              --composer-sha256   Its SHA-256, taken from a source you trust.
              --composer-home     Dedicated Composer home, without config.json, auth.json or composer.json.
              --revision          Source revision the evidence is bound to: 40 or 64 lowercase hexadecimal characters.
              --source-sha256     Source digest the evidence is bound to, measured by the caller.
              --state             Whether that source had uncommitted changes: clean or dirty.

            Exit codes: 0 audit complete, no finding; 1 audit complete with findings (advisories or abandoned packages);
            2 audit incomplete, tool unavailable or invalid input.
            TEXT);
    }
}
