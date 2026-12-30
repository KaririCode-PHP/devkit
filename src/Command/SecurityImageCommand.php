<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use InvalidArgumentException;
use KaririCode\Devkit\Core\Devkit;
use KaririCode\Devkit\Exception\UnreadableScanDocumentException;
use KaririCode\Devkit\Security\DocumentFile;
use KaririCode\Devkit\Security\ExecutionPlan;
use KaririCode\Devkit\Security\ImageSelection;
use KaririCode\Devkit\Security\ProviderScanReport;
use KaririCode\Devkit\Security\ScannedSource;
use KaririCode\Devkit\Security\ScanResult;
use KaririCode\Devkit\Security\ScanStatus;
use KaririCode\Devkit\Security\SecurityConfiguration;
use KaririCode\Devkit\Security\SecurityEvidence;
use KaririCode\Devkit\Security\SecurityOrchestrator;
use KaririCode\Devkit\Security\SecurityPolicy;
use KaririCode\Devkit\Security\SecurityReport;
use KaririCode\Devkit\Security\TrivyFiles;
use KaririCode\Devkit\Security\TrivyImageAdapter;
use KaririCode\Devkit\Security\TrustedPolicyLoader;
use KaririCode\Devkit\Security\Workspace;
use Override;
use Throwable;

/**
 * Vulnerability scan of one explicitly selected container image with a pinned Trivy executable.
 * Nothing else starts it: no other command scans an image, and it needs no container engine.
 * Everything printed is fixed text, a value of the command line or a normalized report field.
 *
 * @internal
 */
final class SecurityImageCommand extends AbstractSecurityScanCommand
{
    private const string FILE = '~\A[^\x00-\x1f\x7f]{1,4095}\z~';
    private const string PATH = '~\A/[^\x00-\x1f\x7f]{1,4095}\z~';
    private const string DIGEST = '/\A[0-9a-f]{64}\z/';

    private const array REQUIRED = [
        'trivy' => SecurityConfiguration::EXECUTABLE_PATH,
        'trivy-version' => '/\A[0-9][0-9.]{0,31}\z/',
        'trivy-sha256' => self::DIGEST,
        'trivy-cache' => self::PATH,
        'policy' => self::FILE,
        'policy-sha256' => self::DIGEST,
        'revision' => '/\A(?:[0-9a-f]{40}|[0-9a-f]{64})\z/',
        'state' => '/\A(?:clean|dirty)\z/',
    ];

    /** Exactly one of `image` and `archive` selects the image; the selection itself is validated afterwards. */
    private const array OPTIONAL = [
        'image' => '/\A.{1,4096}\z/s',
        'archive' => '/\A.{1,4096}\z/s',
        'json' => self::FILE,
        'sarif' => self::FILE,
    ];

    /** Largest budget one bounded run can be given. */
    private const int TIMEOUT_MS = 300_000;
    private const int OUTPUT_BYTES = 16_777_216;

    private const array INCOMPLETE = [
        'unavailable' => 'the Trivy executable was not admitted: it is missing, not a canonical protected path, or its SHA-256 differs from --trivy-sha256.',
        'timeout' => 'Trivy exceeded the limit of 300 seconds; the first scan of a day also downloads the vulnerability database.',
        'error' => 'Trivy gave no admissible report: check that the image exists and can be read without credentials, that it holds a package inventory, the network access to the registry and to the vulnerability database, and the declared Trivy version.',
    ];

    private const string TOO_LARGE = 'Trivy found more than can be listed: a report over 64 MiB or 10,000 vulnerabilities, or one that does not fit the PHP memory limit, for which five times its size is reserved. An image with that many known vulnerabilities needs a newer base image first; a memory limit is raised with php -d memory_limit=<size>.';

    #[Override]
    public function name(): string
    {
        return 'security:image';
    }

    #[Override]
    public function description(): string
    {
        return 'Scan one selected container image for known vulnerabilities with a pinned Trivy executable (trusted Linux host)';
    }

    #[Override]
    public function execute(Devkit $devkit, array $arguments): int
    {
        $options = $this->options($arguments);
        if (null === $options) {
            $this->error('Invalid arguments; see kcode security:image --help.');

            return 2;
        }
        $refusal = $this->refusal($devkit, $options);
        if (null !== $refusal) {
            $this->error($refusal);

            return 2;
        }
        $admitted = $this->admit($options);
        if (\is_string($admitted)) {
            $this->error($admitted);

            return 2;
        }
        [$policy, $image] = $admitted;
        $workspace = Workspace::create('kcode-image-', ['home', 'tmp', 'work']);
        if (null === $workspace) {
            $this->error('The image scan could not be started; verify the temporary directory.');

            return 2;
        }

        try {
            return $this->scan($options, $policy, $image, $workspace);
        } catch (Throwable) {
            $this->error('The image scan could not be started; verify the supplied values and the temporary directory.');

            return 2;
        } finally {
            Workspace::remove($workspace);
        }
    }

    /**
     * The policy and the image, once the policy, the image selection and the Trivy version are admitted;
     * otherwise the fixed reason one of them is not.
     *
     * @param array<string, string> $options
     * @return array{SecurityPolicy, ImageSelection}|string
     */
    private function admit(array $options): array|string
    {
        try {
            $policy = TrustedPolicyLoader::policy(DocumentFile::read($options['policy'], 65_536) ?? throw UnreadableScanDocumentException::policy(), $options['policy-sha256']);
        } catch (InvalidArgumentException) {
            return 'The policy was not admitted: the file must exist, hold at most 64 KiB, match its SHA-256 and follow its schema.';
        }
        $image = isset($options['image']) ? ImageSelection::reference($options['image']) : ImageSelection::archive($options['archive']);
        if (! $image instanceof ImageSelection) {
            return isset($options['image'])
                ? 'The image reference is not valid: select the image by digest, as <repository>@sha256:<64 hexadecimal characters>. A tag is not accepted, because it can name another image later.'
                : 'The image archive must be an existing regular file given by its canonical path.';
        }

        return TrivyImageAdapter::supports($options['trivy-version']) ? [$policy, $image] : 'Unsupported Trivy version: a stable 0.x release, 0.71.1 or newer, is required.';
    }

    /**
     * Scan the image with Trivy from the private workspace, and report the scan.
     *
     * @param array<string, string> $options
     */
    private function scan(array $options, SecurityPolicy $policy, ImageSelection $image, string $workspace): int
    {
        $adapter = new TrivyImageAdapter($options['trivy-version'], $options['trivy-sha256'], $image, new TrivyFiles($options['trivy-cache'], $workspace . '/report.json'));
        $refusal = $adapter->refusal();
        if (null !== $refusal) {
            $this->error($refusal);

            return 2;
        }
        // The evidence is bound to the image: its registry digest, or the SHA-256 of its archive.
        $source = new ScannedSource($options['revision'], $image->sha256, 'dirty' === $options['state']);
        $result = new SecurityOrchestrator()->run(
            $this->configuration($options),
            $policy,
            $source,
            new ExecutionPlan(
                // Trivy runs in an empty private directory: a trivy.yaml or .trivyignore of the project cannot reach it.
                $workspace . '/work',
                [$adapter],
                // Explicit child environment: no registry credential, proxy, Trivy setting or container socket is inherited.
                ['PATH' => '/usr/bin:/bin', 'HOME' => $workspace . '/home', 'TMPDIR' => $workspace . '/tmp'],
            ),
        );
        $scan = new ScanResult(SecurityEvidence::reports($result['evidence']), $result['decision'], $source, $result['sha256']);
        $notes = $this->notes($scan->reports, $adapter);
        $this->describe($image, $adapter);
        $this->line(rtrim(SecurityReport::summary($scan, $policy, [TrivyImageAdapter::ID => $options['trivy-version']], $notes)));

        return $this->record($options, $result['evidence'], $scan);
    }

    /**
     * The configuration of the one provider this command runs: the Trivy executable the options pin.
     *
     * @param array<string, string> $options
     */
    private function configuration(array $options): SecurityConfiguration
    {
        return SecurityConfiguration::fromJson(json_encode([
            'schema_version' => '1.0', 'required' => [TrivyImageAdapter::ID], 'providers' => [[
                'id' => TrivyImageAdapter::ID, 'version' => $options['trivy-version'], 'path' => $options['trivy'],
                'sha256' => $options['trivy-sha256'], 'timeout_ms' => self::TIMEOUT_MS, 'output_bytes' => self::OUTPUT_BYTES,
            ]],
        ], JSON_THROW_ON_ERROR));
    }

    /**
     * Why each provider that did not complete gave no admissible report, by provider id.
     *
     * @param list<ProviderScanReport> $reports
     * @return array<string, string>
     */
    private function notes(array $reports, TrivyImageAdapter $adapter): array
    {
        $notes = [];
        foreach ($reports as $report) {
            if (ScanStatus::Complete !== $report->status) {
                $notes[$report->provider] = ScanStatus::Error === $report->status && $adapter->tooLarge()
                    ? self::TOO_LARGE
                    : self::INCOMPLETE[$report->status->value] ?? 'the scan did not complete.';
            }
        }

        return $notes;
    }

    /** Name the image, and what Trivy found it to be when it could inspect it. */
    private function describe(ImageSelection $image, TrivyImageAdapter $adapter): void
    {
        $this->line($image->archive ? 'Image archive, SHA-256 ' . $image->sha256 : 'Image ' . $image->target);
        $inspected = $adapter->inspected();
        if (null !== $inspected) {
            $this->line('  Image ID: ' . $inspected['id']);
            $this->line('  Operating system: ' . (null === $inspected['os'] ? 'not detected' : $inspected['os'] . ($inspected['end_of_life'] ? ', end of service life' : '')));
            $this->line('  Package inventories checked: ' . implode(', ', $inspected['inventories']));
        }
        $this->line('');
    }

    /**
     * @param list<string> $arguments
     * @return array<string, string>|null Every required option once and exactly one image selection, each in its declared format
     */
    private function options(array $arguments): ?array
    {
        $options = $this->parse($arguments, self::REQUIRED, self::OPTIONAL);

        return null !== $options && (isset($options['image']) xor isset($options['archive'])) ? $options : null;
    }

    #[Override]
    public function help(): void
    {
        $this->line(<<<'TEXT'
            Usage: kcode [--no-docker] security:image (--image=<repository>@sha256:<digest> | --archive=<file>)
                     --trivy=<path> --trivy-version=<x.y.z> --trivy-sha256=<sha256> --trivy-cache=<dir>
                     --policy=<file> --policy-sha256=<sha256> --revision=<commit> --state=<clean|dirty>
                     [--json=<file>] [--sarif=<file>]

            Scans one container image for known vulnerabilities in its operating system and language packages,
            with an independently approved Trivy executable. Only this command scans an image, and only the
            image it is given. It needs no Docker, containerd or Podman: a registry reference is read from its
            registry, an archive from the file. Each option is given once, as --name=value.

              --image          Registry reference pinned by digest, read without credentials. A tag is not
                               accepted. The evidence is bound to that digest.
              --archive        Canonical path of an image archive in the docker save format, for an image that
                               is not in a public registry. The evidence is bound to the SHA-256 of the file.

              --trivy          Canonical absolute path of the Trivy executable (no symbolic link).
              --trivy-version  Its version: a stable 0.x release, 0.71.1 or newer.
              --trivy-sha256   Its SHA-256, taken from a source you trust.
              --trivy-cache    Directory, writable by its owner only, where Trivy keeps its vulnerability
                               database. Trivy downloads the database on the first scan and when it is a day old.
              --policy         Owner policy: the lowest severity that blocks.
              --policy-sha256  Its SHA-256, from a channel the scanned project cannot change.
              --revision       Project revision the scan is recorded for: 40 or 64 lowercase hexadecimal characters.
              --state          Whether that revision had uncommitted changes: clean or dirty.
              --json           Write the canonical evidence JSON to this file.
              --sarif          Write a SARIF 2.1.0 report to this file.

            A distribution release that no longer receives security fixes is reported as a finding of unknown
            severity, which always blocks. An image without a package inventory Trivy can read is not a clean
            image: the scan is incomplete. So is the scan of an image whose Trivy report holds more than 64 MiB
            or 10,000 vulnerabilities, or does not fit the PHP memory limit: it cannot be listed.

            Exit codes: 0 scan complete and no finding blocks; 1 scan complete and findings block; 2 scan
            incomplete, Trivy unavailable or invalid input.
            TEXT);
    }
}
