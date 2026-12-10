<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use InvalidArgumentException;
use KaririCode\Devkit\Core\Devkit;
use KaririCode\Devkit\Exception\DevkitException;
use KaririCode\Devkit\Security\DocumentFile;
use KaririCode\Devkit\Security\ExecutionPlan;
use KaririCode\Devkit\Security\LoopbackTarget;
use KaririCode\Devkit\Security\ScannedSource;
use KaririCode\Devkit\Security\ScanResult;
use KaririCode\Devkit\Security\ScanStatus;
use KaririCode\Devkit\Security\SecurityConfiguration;
use KaririCode\Devkit\Security\SecurityEvidence;
use KaririCode\Devkit\Security\SecurityOrchestrator;
use KaririCode\Devkit\Security\SecurityPolicy;
use KaririCode\Devkit\Security\SecurityReport;
use KaririCode\Devkit\Security\TrustedPolicyLoader;
use KaririCode\Devkit\Security\Workspace;
use KaririCode\Devkit\Security\ZapDastAdapter;
use KaririCode\Devkit\Security\ZapRuntime;
use Override;
use RuntimeException;
use Throwable;

/**
 * Active scan of one explicitly selected and authorized application with a pinned OWASP ZAP release.
 * Nothing else starts it: no other command sends an attack request, and this one sends them to the
 * loopback interface only. Everything printed is fixed text, a value of the command line or a normalized
 * report field.
 */
final class SecurityDastCommand extends AbstractCommand
{
    private const string FILE = '~\A[^\x00-\x1f\x7f]{1,4095}\z~';
    private const string PATH = '~\A/[^\x00-\x1f\x7f]{1,4095}\z~';
    private const string DIGEST = '/\A[0-9a-f]{64}\z/';

    /** The target itself is validated afterwards, so that a refused one gets its own explanation. */
    private const array REQUIRED = [
        'target' => '/\A.{1,256}\z/s',
        'authorization' => self::FILE,
        'authorization-sha256' => self::DIGEST,
        'zap' => self::PATH,
        'zap-version' => '/\A[0-9][0-9.]{0,31}\z/',
        'zap-sha256' => self::DIGEST,
        'policy' => self::FILE,
        'policy-sha256' => self::DIGEST,
        'revision' => '/\A(?:[0-9a-f]{40}|[0-9a-f]{64})\z/',
        'state' => '/\A(?:clean|dirty)\z/',
    ];

    private const array OPTIONAL = [
        'java-home' => self::PATH,
        // 1 to 300: the largest budget one bounded run can be given.
        'max-seconds' => '/\A(?:[1-9][0-9]?|[12][0-9]{2}|300)\z/',
        'json' => self::FILE,
        'sarif' => self::FILE,
    ];

    private const int MAX_SECONDS = 300;
    private const int OUTPUT_BYTES = 16_777_216;

    private const array INCOMPLETE = [
        'unavailable' => 'the ZAP launcher was not admitted: it is missing, not a canonical protected path, or its SHA-256 differs from --zap-sha256.',
        'timeout' => 'ZAP exceeded the limit of %d seconds and was stopped; the application received only part of the scan.',
        'error' => 'ZAP gave no admissible report: check that the application answers at the target, that Java 17 or newer is in /usr/bin or /bin or is named by --java-home, that the temporary directory has 300 MB free, and the declared ZAP version.',
    ];

    private const string TOO_LARGE = 'ZAP reported more than can be listed: a report over 8 MiB or 10,000 findings, one that does not fit the PHP memory limit, for which five times its size is reserved, or a request whose path and input name take more than 1,024 characters. Scan a smaller copy of the application; a memory limit is raised with php -d memory_limit=<size>.';

    private const string STRAYED = 'ZAP reported a site or a request outside the authorized target, so its result was discarded: something else may have been scanned. Check what the application links and redirects to, and that nothing else uses the proxy ZAP opens on the loopback interface while it scans.';

    #[Override]
    public function name(): string
    {
        return 'security:dast';
    }

    #[Override]
    public function description(): string
    {
        return 'Attack one authorized application on the loopback interface with a pinned OWASP ZAP release (trusted Linux host)';
    }

    #[Override]
    public function execute(Devkit $devkit, array $arguments): int
    {
        $options = $this->options($arguments);
        if (null === $options) {
            $this->error('Invalid arguments; see kcode security:dast --help.');

            return 2;
        }

        try {
            $devkit->context();
            $refusal = $devkit->executor()->isContainerized() ? 'security:dast runs on the trusted host only; pass --no-docker.' : $this->unwritable($options);
        } catch (DevkitException) {
            $refusal = 'No Composer project found: run inside a directory tree that has a valid composer.json.';
        }
        if (null !== $refusal) {
            $this->error($refusal);

            return 2;
        }

        try {
            $policy = TrustedPolicyLoader::policy(DocumentFile::read($options['policy'], 65_536) ?? throw new InvalidArgumentException('Unreadable policy.'), $options['policy-sha256']);
        } catch (InvalidArgumentException) {
            $this->error('The policy was not admitted: the file must exist, hold at most 64 KiB, match its SHA-256 and follow its schema.');

            return 2;
        }
        $target = LoopbackTarget::fromOrigin($options['target']);
        if (! $target instanceof LoopbackTarget) {
            $this->error('The target is not valid: give the origin of an application that listens on the loopback interface of this host, as http://127.0.0.1:<port>, with a port from 1024 to 65535 and without a path. No other address can be scanned.');

            return 2;
        }

        try {
            $authorization = TrustedPolicyLoader::authorization(DocumentFile::read($options['authorization'], 65_536) ?? throw new InvalidArgumentException('Unreadable authorization.'), $options['authorization-sha256']);
        } catch (InvalidArgumentException) {
            $this->error('The authorization was not admitted: the file must exist, hold at most 64 KiB, match its SHA-256 and be the canonical JSON of its schema, such as {"authorized_targets":["http://127.0.0.1:8080"],"schema_version":"1.0"}.');

            return 2;
        }
        if (! $authorization->allows($target)) {
            $this->error('The target is not authorized: the authorization document does not list it. Nothing was scanned.');

            return 2;
        }
        if (! ZapDastAdapter::supports($options['zap-version'])) {
            $this->error('Unsupported ZAP version: a stable 2.x release, 2.17.1 or newer, is required.');

            return 2;
        }
        $workspace = Workspace::create('kcode-dast-', ['home', 'tmp', 'work', 'zap']);
        if (null === $workspace) {
            $this->error('The scan could not be started; verify the temporary directory.');

            return 2;
        }

        try {
            $port = ZapDastAdapter::proxyPort($target) ?? throw new RuntimeException('No free loopback port.');
            $adapter = new ZapDastAdapter($options['zap-version'], $options['zap-sha256'], $target, new ZapRuntime($options['zap'], $workspace, $port, $options['java-home'] ?? null));
            $refusal = $adapter->refusal();
            if (null !== $refusal) {
                $this->error($refusal);

                return 2;
            }
            if (false === @file_put_contents($workspace . '/plan.yaml', $adapter->plan())) {
                throw new RuntimeException('The plan cannot be written.');
            }

            return $this->scan($options, $policy, $target, $adapter, $workspace);
        } catch (Throwable) {
            $this->error('The scan could not be started; verify the supplied values, the temporary directory and that a loopback port is free.');

            return 2;
        } finally {
            Workspace::remove($workspace);
        }
    }

    /** @param array<string, string> $options */
    private function scan(array $options, SecurityPolicy $policy, LoopbackTarget $target, ZapDastAdapter $adapter, string $workspace): int
    {
        $seconds = (int) ($options['max-seconds'] ?? self::MAX_SECONDS);
        $configuration = SecurityConfiguration::fromJson(json_encode([
            'schema_version' => '1.0', 'required' => [ZapDastAdapter::ID], 'providers' => [[
                'id' => ZapDastAdapter::ID, 'version' => $options['zap-version'], 'path' => $options['zap'],
                'sha256' => $options['zap-sha256'], 'timeout_ms' => $seconds * 1000, 'output_bytes' => self::OUTPUT_BYTES,
            ]],
        ], JSON_THROW_ON_ERROR));
        $dirty = 'dirty' === $options['state'];
        $result = new SecurityOrchestrator()->run(
            $configuration,
            $policy,
            // The evidence is bound to the target: the SHA-256 of its origin.
            new ScannedSource($options['revision'], $target->sha256, $dirty),
            new ExecutionPlan(
                // ZAP is started in an empty private directory, and moves to its own installation.
                $workspace . '/work',
                [$adapter],
                $adapter->environment(),
            ),
        );
        $reports = SecurityEvidence::reports($result['evidence']);
        $notes = [];
        foreach ($reports as $report) {
            if (ScanStatus::Complete !== $report->status) {
                $notes[$report->provider] = match (true) {
                    ScanStatus::Error === $report->status && $adapter->strayed() => self::STRAYED,
                    ScanStatus::Error === $report->status && $adapter->tooLarge() => self::TOO_LARGE,
                    default => \sprintf(self::INCOMPLETE[$report->status->value] ?? 'the scan did not complete.', $seconds),
                };
            }
        }
        $this->line('Active scan of ' . $target->origin);
        $this->line('  Target SHA-256: ' . $target->sha256);
        $this->line('  Authorization SHA-256: ' . $options['authorization-sha256']);
        $this->line('');
        $this->line(rtrim(SecurityReport::summary(new ScanResult($reports, $result['decision'], new ScannedSource($options['revision'], $target->sha256, $dirty), $result['sha256']), $policy, [ZapDastAdapter::ID => $options['zap-version']], $notes)));
        $written = (! isset($options['json']) || DocumentFile::write($options['json'], $result['evidence']))
            && (! isset($options['sarif']) || DocumentFile::write($options['sarif'], SecurityReport::sarif(new ScanResult($reports, $result['decision'], new ScannedSource($options['revision'], $target->sha256, $dirty), $result['sha256']), [])));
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

    /**
     * @param list<string> $arguments
     * @return array<string, string>|null Every required option once, each in its declared format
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

    /**
     * @param array<string, string> $options
     * @return string|null Fixed reason a report file cannot be written; null when both can
     */
    private function unwritable(array $options): ?string
    {
        foreach (['json', 'sarif'] as $name) {
            $path = $options[$name] ?? null;
            if (null !== $path && ! DocumentFile::writable($path)) {
                return \sprintf('--%s must name a file in an existing directory, not a directory or a symbolic link.', $name);
            }
        }

        return isset($options['json'], $options['sarif']) && $options['json'] === $options['sarif'] ? '--json and --sarif must name different files.' : null;
    }

    #[Override]
    public function help(): void
    {
        $this->line(<<<'TEXT'
            Usage: kcode [--no-docker] security:dast --target=http://127.0.0.1:<port>
                     --authorization=<file> --authorization-sha256=<sha256>
                     --zap=<path> --zap-version=<x.y.z> --zap-sha256=<sha256>
                     --policy=<file> --policy-sha256=<sha256> --revision=<commit> --state=<clean|dirty>
                     [--java-home=<dir>] [--max-seconds=<1-300>] [--json=<file>] [--sarif=<file>]

            Attacks one running application with an independently approved OWASP ZAP release and reports what
            it finds. ZAP crawls the application from its root, submits its forms and sends requests built to
            break it: run this only against a disposable copy that holds no real data, on a host or in a
            network you isolated for it. Only this command starts an active scan, and only against the target
            it is given. It starts neither the application nor any isolation. Each option is given once, as
            --name=value.

              --target                Origin of the application: an address of the loopback interface of this
                                      host and a port from 1024 to 65535. Nothing else can be scanned.
              --authorization         Owner authorization: the origins that may be attacked. The target must
                                      be one of them.
              --authorization-sha256  Its SHA-256, from a channel the scanned project cannot change.

              --zap                   Canonical absolute path of the zap.sh of an extracted ZAP release (no
                                      symbolic link), in an installation only its owner can write.
              --zap-version           Its version: a stable 2.x release, 2.17.1 or newer.
              --zap-sha256            SHA-256 of that zap.sh, taken from a source you trust.
              --policy                Owner policy: the lowest severity that blocks.
              --policy-sha256         Its SHA-256, from a channel the scanned project cannot change.
              --revision              Project revision the scan is recorded for: 40 or 64 lowercase
                                      hexadecimal characters.
              --state                 Whether that revision had uncommitted changes: clean or dirty.
              --java-home             Java installation that runs ZAP, version 17 or newer. Without it, java
                                      is taken from /usr/bin or /bin.
              --max-seconds           Time ZAP is given, from 1 to 300 seconds (default 300). A scan that is
                                      not done by then is stopped and reported as incomplete.
              --json                  Write the canonical evidence JSON to this file.
              --sarif                 Write a SARIF 2.1.0 report to this file.

            A finding names the request method and the path, the input when ZAP names one, the reference of
            the ZAP alert, its risk as the severity, its confidence and its weakness (CWE). Titles,
            descriptions, attacks and responses stay with ZAP. A ZAP report that names any other site is
            discarded, and the scan is incomplete.

            Exit codes: 0 scan complete and no finding blocks; 1 scan complete and findings block; 2 scan
            incomplete, ZAP unavailable, target not authorized or invalid input.
            TEXT);
    }
}
