<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use InvalidArgumentException;
use stdClass;

/**
 * Trivy vulnerability scan of one selected container image: a registry reference read from the registry,
 * without a container engine, or an image archive. Only the package, its version, the vulnerability
 * identifier and its classification are kept: never a title, a description or a link.
 */
final class TrivyImageAdapter implements ScanProvider
{
    public const string ID = 'trivy-image';

    /** Rule of the finding that reports a distribution release without security fixes. */
    public const string END_OF_LIFE = 'os-end-of-service-life';

    /** Exit status asked of Trivy for "vulnerabilities found"; it uses 1 for its own failures. */
    private const int FOUND = 3;

    private const array SEVERITIES = ['UNKNOWN' => 'unknown', 'LOW' => 'low', 'MEDIUM' => 'medium', 'HIGH' => 'high', 'CRITICAL' => 'critical'];

    private const string CVSS = '~\ACVSS:(?:3\.[01]|4\.0)(?:/[A-Z]{1,4}:[A-Z0-9]{1,4}){1,40}\z~';

    /**
     * Largest report that is read. Trivy writes 3.3 to 5.3 kilobytes for each vulnerability, most of it advisory
     * text, so the report of an ordinary image is larger than one bounded run may print: Trivy writes it to a
     * file. This size holds the findings one provider report may hold.
     */
    private const int REPORT_BYTES = 67_108_864;

    /**
     * Memory reserved for reading and decoding a report, as a multiple of its size. The Trivy 0.77.0 reports of
     * five public images, of 2,746 to 15,273 vulnerabilities, took 3.3 to 3.8 times their size.
     */
    private const int MEMORY_FACTOR = 5;

    /** @var array{id: string, os: ?string, end_of_life: bool, inventories: list<string>}|null */
    private ?array $inspected = null;

    private bool $tooLarge = false;

    /**
     * @param string $cache Directory where Trivy keeps its vulnerability database between runs
     * @param string $output File in the private directory of this run that Trivy writes its report to
     */
    public function __construct(
        private readonly string $version,
        private readonly string $sha256,
        private readonly ImageSelection $image,
        private readonly string $cache,
        private readonly string $output,
    ) {
        if (! self::supports($version)) {
            throw new InvalidArgumentException('Unsupported Trivy version.');
        }
    }

    /**
     * Stable 0.x releases from 0.71.1, the first with the fix for CVE-2026-55092 in the database download.
     * That leaves out 0.69.4 to 0.69.6, which an attacker published in March 2026.
     */
    public static function supports(string $version): bool
    {
        return 1 === preg_match('/\A0\.[0-9]{1,4}\.[0-9]{1,4}\z/', $version) && version_compare($version, '0.71.1', '>=');
    }

    #[\Override]
    public function id(): string
    {
        return self::ID;
    }

    /** The database decides what is reported, so the directory that holds it must belong to one user. */
    #[\Override]
    public function refusal(): ?string
    {
        clearstatcache(true);
        $mode = realpath($this->cache) === $this->cache && is_dir($this->cache) ? @fileperms($this->cache) : false;

        return false === $mode || 0 !== ($mode & 0o022)
            ? 'The Trivy cache must be an existing directory given by its canonical path, writable by its owner only.'
            : null;
    }

    #[\Override]
    public function arguments(): array
    {
        if (null !== $this->refusal()) {
            throw new InvalidArgumentException('The image cannot be scanned reliably.');
        }

        return [
            'image', '--scanners=vuln', '--format=json', '--quiet', '--exit-code=' . self::FOUND,
            // Trivy's own limit stays above the one this run is given, so a slow scan ends as a timeout.
            '--timeout=6m0s', '--disable-telemetry', '--skip-version-check', '--list-all-pkgs=false',
            '--cache-dir=' . $this->cache, '--output=' . $this->output,
            // A reference is read from its registry only: never from a Docker, containerd or Podman socket.
            ...($this->image->archive ? ['--input=' . $this->image->target] : ['--image-src=remote', $this->image->target]),
        ];
    }

    #[\Override]
    public function normalize(BoundedResult $result): array
    {
        if (ExecutionOutcome::Completed !== $result->outcome || ! \in_array($result->exitCode, [0, self::FOUND], true)) {
            throw new InvalidArgumentException('Trivy did not produce an admissible result.');
        }
        clearstatcache(true, $this->output);
        $size = is_file($this->output) ? filesize($this->output) : false;
        $this->tooLarge = false !== $size && ($size > self::REPORT_BYTES || ! self::fits($size));
        $bytes = false === $size || $this->tooLarge ? null : DocumentFile::read($this->output, self::REPORT_BYTES);
        if (null === $bytes) {
            throw new InvalidArgumentException('Trivy wrote no report, or one too large to read.');
        }
        $report = json_decode($bytes, false, 64, JSON_THROW_ON_ERROR);
        unset($bytes);
        $tool = $report instanceof stdClass ? ($report->Trivy ?? null) : null;
        $metadata = $report instanceof stdClass ? ($report->Metadata ?? null) : null;
        if (! $report instanceof stdClass || 2 !== ($report->SchemaVersion ?? null) || 'container_image' !== ($report->ArtifactType ?? null)
            || ! $tool instanceof stdClass || $this->version !== ($tool->Version ?? null) || ! $metadata instanceof stdClass) {
            throw new InvalidArgumentException('Unsupported Trivy report, or the executable is not the declared release.');
        }
        $id = $metadata->ImageID ?? null;
        if (! \is_string($id) || 1 !== preg_match('/\Asha256:[0-9a-f]{64}\z/', $id) || ! $this->scanned($metadata->RepoDigests ?? null)) {
            throw new InvalidArgumentException('Trivy does not report the selected image.');
        }
        $results = $report->Results ?? [];
        if (! \is_array($results) || ! array_is_list($results)) {
            throw new InvalidArgumentException('Invalid Trivy results.');
        }
        $findings = [];
        $inventories = [];
        foreach ($results as $entry) {
            $class = $entry instanceof stdClass ? ($entry->Class ?? null) : null;
            $type = $entry instanceof stdClass ? ($entry->Type ?? null) : null;
            $vulnerabilities = $entry instanceof stdClass ? ($entry->Vulnerabilities ?? []) : null;
            if (! \in_array($class, ['os-pkgs', 'lang-pkgs'], true) || ! \is_string($type) || '' === $type
                || ! \is_array($vulnerabilities) || ! array_is_list($vulnerabilities)) {
                throw new InvalidArgumentException('Unsupported Trivy result.');
            }
            $inventories[] = \sprintf('%s (%s)', self::token($type), $class);
            foreach ($vulnerabilities as $vulnerability) {
                $findings[] = $this->vulnerability($type, $vulnerability);
            }
        }
        // An image without a package inventory Trivy can read was not checked at all: that is not a clean result.
        if ([] === $inventories || (self::FOUND === $result->exitCode) !== ([] !== $findings)) {
            throw new InvalidArgumentException('Trivy checked no package inventory, or its exit status contradicts its report.');
        }
        $os = $metadata->OS ?? null;
        $release = null;
        $ended = false;
        if ($os instanceof stdClass) {
            $family = $os->Family ?? null;
            $name = $os->Name ?? null;
            if (! \is_string($family) || '' === $family || ! \is_string($name) || '' === $name) {
                throw new InvalidArgumentException('Invalid Trivy operating system report.');
            }
            $release = self::token($family) . ' ' . self::token($name);
            $ended = true === ($os->EOSL ?? false);
        }
        if (null !== $release && $ended) {
            // Trivy grades no severity here; unknown always blocks.
            $findings[] = $this->finding('os/' . str_replace(' ', '@', $release), self::END_OF_LIFE, 'unknown', null, null, [null, null]);
        }
        // The archive is measured before the scan: evidence for a file that changed meanwhile would name other bytes.
        if (! $this->image->unchanged()) {
            throw new InvalidArgumentException('The image archive changed during the scan.');
        }
        $normalized = FindingSet::normalize($findings);
        if (\count($normalized) > ProviderScanReport::MAX_FINDINGS) {
            $this->tooLarge = true;

            throw new InvalidArgumentException('Trivy reported more vulnerabilities than one report holds.');
        }
        sort($inventories, SORT_STRING);
        $this->inspected = ['id' => $id, 'os' => $release, 'end_of_life' => $ended, 'inventories' => array_values(array_unique($inventories))];

        return $normalized;
    }

    /**
     * What Trivy said it scanned, once a report was admitted: the image ID, the distribution release and
     * the package inventories it checked. Null before that, and after a report that was not admitted.
     * @return array{id: string, os: ?string, end_of_life: bool, inventories: list<string>}|null
     */
    public function inspected(): ?array
    {
        return $this->inspected;
    }

    /**
     * Whether the last run left a report too large to list: over the size or the findings that are read, or over
     * the memory limit of this process. The image was scanned, and what Trivy found cannot be reported.
     */
    public function tooLarge(): bool
    {
        return $this->tooLarge;
    }

    /** Whether reading and decoding a report of this size fits the memory limit of this process: running over it cannot be caught. */
    private static function fits(int $bytes): bool
    {
        $configured = \ini_get('memory_limit');
        $limit = \is_string($configured) && '' !== $configured ? ini_parse_quantity($configured) : -1;

        return $limit <= 0 || $bytes * self::MEMORY_FACTOR <= $limit - memory_get_usage(true);
    }

    /** A reference is scanned when Trivy names its digest; an archive has no registry digest to compare. */
    private function scanned(mixed $digests): bool
    {
        if ($this->image->archive) {
            return true;
        }
        if (! \is_array($digests)) {
            return false;
        }
        foreach ($digests as $digest) {
            if (\is_string($digest) && str_ends_with($digest, '@sha256:' . $this->image->sha256)) {
                return true;
            }
        }

        return false;
    }

    private function vulnerability(string $type, mixed $vulnerability): SecurityFinding
    {
        $id = $vulnerability instanceof stdClass ? ($vulnerability->VulnerabilityID ?? null) : null;
        $package = $vulnerability instanceof stdClass ? ($vulnerability->PkgName ?? null) : null;
        $installed = $vulnerability instanceof stdClass ? ($vulnerability->InstalledVersion ?? null) : null;
        $severity = $vulnerability instanceof stdClass ? ($vulnerability->Severity ?? null) : null;
        if (! $vulnerability instanceof stdClass || ! \is_string($id) || ! \is_string($package) || '' === $package
            || ! \is_string($installed) || '' === $installed || ! \is_string($severity) || ! isset(self::SEVERITIES[$severity])) {
            throw new InvalidArgumentException('Invalid Trivy vulnerability.');
        }
        $cwe = null;
        $weaknesses = $vulnerability->CweIDs ?? [];
        foreach (\is_array($weaknesses) ? $weaknesses : [] as $weakness) {
            if (\is_string($weakness) && 1 === preg_match('/\ACWE-[1-9][0-9]{0,8}\z/', $weakness)) {
                $cwe = $weakness;

                break;
            }
        }

        return $this->finding(
            self::token($type) . '/' . self::token($package) . '@' . self::token($installed),
            $id,
            self::SEVERITIES[$severity],
            1 === preg_match('/\ACVE-[0-9]{4}-[0-9]{4,16}\z/', $id) ? $id : null,
            $cwe,
            self::cvss($vulnerability),
        );
    }

    /**
     * The CVSS of the source Trivy took the severity from, so score and severity never come from two sources.
     * @return array{?int, ?string} Score in tenths and vector; both null when that source gives no version 3 or 4 vector
     */
    private static function cvss(stdClass $vulnerability): array
    {
        $source = $vulnerability->SeveritySource ?? null;
        $sources = $vulnerability->CVSS ?? null;
        $entry = \is_string($source) && $sources instanceof stdClass ? (get_object_vars($sources)[$source] ?? null) : null;
        if (! $entry instanceof stdClass) {
            return [null, null];
        }
        foreach ([['V3Vector', 'V3Score'], ['V40Vector', 'V40Score']] as [$vectorField, $scoreField]) {
            $vector = $entry->{$vectorField} ?? null;
            $score = $entry->{$scoreField} ?? null;
            if (\is_string($vector) && 1 === preg_match(self::CVSS, $vector) && (\is_int($score) || \is_float($score)) && $score >= 0 && $score <= 10) {
                return [(int) round((float) $score * 10.0), $vector];
            }
        }

        return [null, null];
    }

    /** A name Trivy reports, as part of a subject: a byte outside the subject alphabet becomes an underscore. */
    private static function token(string $value): string
    {
        return (string) preg_replace('~[^A-Za-z0-9._:/@+\~-]~', '_', $value);
    }

    /** @param array{?int, ?string} $cvss */
    private function finding(string $subject, string $rule, string $severity, ?string $cve, ?string $cwe, array $cvss): SecurityFinding
    {
        return SecurityFinding::fromArray([
            'schema_version' => '1.0', 'provider' => self::ID, 'provider_version' => $this->version,
            'provider_sha256' => $this->sha256, 'category' => 'infrastructure', 'subject_kind' => 'package',
            'subject' => $subject, 'line' => null, 'rule' => $rule, 'occurrence' => $rule,
            'severity' => $severity, 'confidence' => 'unknown', 'cve' => $cve, 'cwe' => $cwe,
            'cvss_tenths' => $cvss[0], 'cvss_vector' => $cvss[1],
        ]);
    }
}
