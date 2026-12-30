<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use KaririCode\Devkit\Core\Devkit;
use KaririCode\Devkit\Security\ActiveScanAuthorization;
use KaririCode\Devkit\Security\ExecutionBudget;
use KaririCode\Devkit\Security\ExecutionPlan;
use KaririCode\Devkit\Security\LoopbackTarget;
use KaririCode\Devkit\Security\OwnerFile;
use KaririCode\Devkit\Security\ProviderScanReport;
use KaririCode\Devkit\Security\ScannedSource;
use KaririCode\Devkit\Security\ScanStatus;
use KaririCode\Devkit\Security\SecurityConfiguration;
use KaririCode\Devkit\Security\SecurityOrchestrator;
use KaririCode\Devkit\Security\SecurityPolicy;
use KaririCode\Devkit\Security\SecurityReport;
use KaririCode\Devkit\Security\Workspace;
use KaririCode\Devkit\Security\ZapDastAdapter;
use KaririCode\Devkit\Security\ZapRuntime;
use KaririCode\Devkit\ValueObject\GitRevision;
use KaririCode\Devkit\ValueObject\Refusal;
use KaririCode\Devkit\ValueObject\Sha256;
use Override;
use Throwable;

/**
 * Runs an active scan of one explicitly selected and authorized application with a pinned OWASP ZAP release. Nothing
 * else starts it: no other command sends an attack request, and this one sends them to the loopback interface only.
 * Everything printed is fixed text, a value of the command line or a normalized report field.
 *
 * @internal
 */
final class SecurityDastCommand extends AbstractSecurityScanCommand
{
    private const string FILE = '~\A[^\x00-\x1f\x7f]{1,4095}\z~';
    private const string PATH = '~\A/[^\x00-\x1f\x7f]{1,4095}\z~';

    /** The target itself is validated afterwards, so that a refused one gets its own explanation. */
    private const array REQUIRED = [
        'target' => '/\A.{1,256}\z/s',
        'authorization' => self::FILE,
        'authorization-sha256' => Sha256::PATTERN,
        'zap' => SecurityConfiguration::EXECUTABLE_PATH,
        'zap-version' => '/\A[0-9][0-9.]{0,31}\z/',
        'zap-sha256' => Sha256::PATTERN,
        'policy' => self::FILE,
        'policy-sha256' => Sha256::PATTERN,
        'revision' => GitRevision::PATTERN,
        'state' => ScannedSource::STATE,
    ];

    private const array OPTIONAL = [
        'java-home' => self::PATH,
        // 1 to 300: the largest budget one bounded run can be given.
        'max-seconds' => '/\A(?:[1-9][0-9]?|[12][0-9]{2}|300)\z/',
        'json' => self::FILE,
        'sarif' => self::FILE,
    ];

    private const int MAX_SECONDS = 300;

    private const array INCOMPLETE = [
        ScanStatus::Unavailable->value => 'the ZAP launcher was not admitted: it is missing, not a canonical protected path, or its SHA-256 differs from --zap-sha256.',
        ScanStatus::Timeout->value => 'ZAP exceeded the limit of %d seconds and was stopped; the application received only part of the scan.',
        ScanStatus::Error->value => 'ZAP gave no admissible report: check that the application answers at the target, that Java 17 or newer is in /usr/bin or /bin or is named by --java-home, that the temporary directory has 300 MB free, and the declared ZAP version.',
    ];

    private const string NOT_STARTED = 'The scan could not be started; verify the supplied values, the temporary directory and that a loopback port is free.';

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
        $options = $this->parse($arguments, self::REQUIRED, self::OPTIONAL);
        if (null === $options) {
            $this->error('Invalid arguments; see kcode security:dast --help.');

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
        $workspace = Workspace::create('kcode-dast-', ['home', 'tmp', 'work', 'zap']);
        if (null === $workspace) {
            $this->error('The scan could not be started; verify the temporary directory.');

            return 2;
        }

        try {
            return $this->scan($options, $admitted, $workspace);
        } catch (Throwable) {
            $this->error(self::NOT_STARTED);

            return 2;
        } finally {
            Workspace::remove($workspace);
        }
    }

    /**
     * The policy and the target, once the policy, the target, its authorization and the ZAP version are
     * admitted; otherwise why one of them is not.
     *
     * @param array<string, string> $options
     */
    private function admit(array $options): AdmittedApplicationScan|Refusal
    {
        $policy = new OwnerFile($options['policy'], Sha256::from($options['policy-sha256']))->policy();
        if (! $policy instanceof SecurityPolicy) {
            return new Refusal('The policy was not admitted: the file must exist, hold at most 64 KiB, match its SHA-256 and follow its schema.');
        }
        $target = LoopbackTarget::fromOrigin($options['target']);
        if (! $target instanceof LoopbackTarget) {
            return new Refusal('The target is not valid: give the origin of an application that listens on the loopback interface of this host, as http://127.0.0.1:<port>, with a port from 1024 to 65535 and without a path. No other address can be scanned.');
        }
        $authorization = new OwnerFile($options['authorization'], Sha256::from($options['authorization-sha256']))->authorization();
        if (! $authorization instanceof ActiveScanAuthorization) {
            return new Refusal('The authorization was not admitted: the file must exist, hold at most 64 KiB, match its SHA-256 and be the canonical JSON of its schema, such as {"authorized_targets":["http://127.0.0.1:8080"],"schema_version":"1.0"}.');
        }
        if (! $authorization->allows($target)) {
            return new Refusal('The target is not authorized: the authorization document does not list it. Nothing was scanned.');
        }

        return ZapDastAdapter::supports($options['zap-version'])
            ? new AdmittedApplicationScan($policy, $target)
            : new Refusal('Unsupported ZAP version: a stable 2.x release, 2.17.1 or newer, is required.');
    }

    /**
     * Start ZAP against the target from the private workspace, and report the scan.
     *
     * @param array<string, string> $options
     */
    private function scan(array $options, AdmittedApplicationScan $admitted, string $workspace): int
    {
        $target = $admitted->target;
        $adapter = $this->adapter($options, $target, $workspace);
        if ($adapter instanceof Refusal) {
            $this->error($adapter->reason);

            return 2;
        }
        $seconds = (int) ($options['max-seconds'] ?? self::MAX_SECONDS);
        $scan = new SecurityOrchestrator()->run(
            $this->configuration($options, $seconds),
            $admitted->policy,
            // The evidence is bound to the target: the SHA-256 of its origin.
            ScannedSource::declared(GitRevision::from($options['revision']), $target->sha256, $options['state']),
            // ZAP is started in an empty private directory, and moves to its own installation.
            new ExecutionPlan($workspace . '/work', [$adapter], $adapter->environment()),
        );
        $notes = $this->notes($scan->reports, $adapter, $seconds);
        $this->line('Active scan of ' . $target->origin);
        $this->line('  Target SHA-256: ' . $target->sha256->digits);
        $this->line('  Authorization SHA-256: ' . $options['authorization-sha256']);
        $this->line('');
        $this->line(rtrim(SecurityReport::summary($scan, $admitted->policy, [ZapDastAdapter::ID => $options['zap-version']], $notes)));

        return $this->record($options, $scan);
    }

    /**
     * The ZAP adapter for the target, with its proxy on a free loopback port and its plan in the workspace; otherwise
     * why the scan cannot start.
     *
     * @param array<string, string> $options
     */
    private function adapter(array $options, LoopbackTarget $target, string $workspace): ZapDastAdapter|Refusal
    {
        $port = ZapDastAdapter::proxyPort($target);
        if (null === $port) {
            return new Refusal(self::NOT_STARTED);
        }
        $adapter = new ZapDastAdapter($options['zap-version'], Sha256::from($options['zap-sha256']), $target, new ZapRuntime($options['zap'], $workspace, $port, $options['java-home'] ?? null));
        $refusal = $adapter->refusal();
        if (null === $refusal && false === @file_put_contents($workspace . '/plan.yaml', $adapter->plan())) {
            $refusal = self::NOT_STARTED;
        }

        return null === $refusal ? $adapter : new Refusal($refusal);
    }

    /**
     * The configuration of the one provider this command runs: the ZAP launcher the options pin, within the
     * time limit of the scan.
     *
     * @param array<string, string> $options
     */
    private function configuration(array $options, int $seconds): SecurityConfiguration
    {
        return SecurityConfiguration::fromJson(json_encode([
            'schema_version' => '1.0', 'required' => [ZapDastAdapter::ID], 'providers' => [[
                'id' => ZapDastAdapter::ID, 'version' => $options['zap-version'], 'path' => $options['zap'],
                'sha256' => $options['zap-sha256'], 'timeout_ms' => $seconds * 1000, 'output_bytes' => ExecutionBudget::MAX_OUTPUT_BYTES,
            ]],
        ], JSON_THROW_ON_ERROR));
    }

    /**
     * Why each provider that did not complete gave no admissible report, by provider id.
     *
     * @param list<ProviderScanReport> $reports
     * @return array<string, string>
     */
    private function notes(array $reports, ZapDastAdapter $adapter, int $seconds): array
    {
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

        return $notes;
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
