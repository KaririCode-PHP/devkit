<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use KaririCode\Devkit\Core\Decoded;
use KaririCode\Devkit\Exception\TrivyChangedImageArchiveException;
use KaririCode\Devkit\Exception\TrivyIncompleteScanException;
use KaririCode\Devkit\Exception\TrivyInvalidReportException;
use KaririCode\Devkit\Exception\TrivyUnauditableImageException;
use KaririCode\Devkit\Exception\TrivyUnsupportedVersionException;
use stdClass;

/**
 * Trivy vulnerability scan of one selected container image: a registry reference read from the registry,
 * without a container engine, or an image archive. Only the package, its version, the vulnerability
 * identifier and its classification are kept: never a title, a description or a link.
 *
 * @internal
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

    public function __construct(
        private readonly string $version,
        private readonly string $sha256,
        private readonly ImageSelection $image,
        private readonly TrivyFiles $files,
    ) {
        if (! self::supports($version)) {
            throw TrivyUnsupportedVersionException::unsupported();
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
        $cache = $this->files->cache;
        $mode = realpath($cache) === $cache && is_dir($cache) ? @fileperms($cache) : false;

        return false === $mode || 0 !== ($mode & 0o022)
            ? 'The Trivy cache must be an existing directory given by its canonical path, writable by its owner only.'
            : null;
    }

    #[\Override]
    public function arguments(): array
    {
        if (null !== $this->refusal()) {
            throw TrivyUnauditableImageException::targetRefused();
        }

        return [
            'image', '--scanners=vuln', '--format=json', '--quiet', '--exit-code=' . self::FOUND,
            // Trivy's own limit stays above the one this run is given, so a slow scan ends as a timeout.
            '--timeout=6m0s', '--disable-telemetry', '--skip-version-check', '--list-all-pkgs=false',
            '--cache-dir=' . $this->files->cache, '--output=' . $this->files->output,
            // A reference is read from its registry only: never from a Docker, containerd or Podman socket.
            ...($this->image->archive ? ['--input=' . $this->image->target] : ['--image-src=remote', $this->image->target]),
        ];
    }

    #[\Override]
    public function normalize(BoundedResult $result): array
    {
        // What an earlier report left belongs to that report, whatever this one turns out to be.
        $this->inspected = null;
        $this->tooLarge = false;
        if (ExecutionOutcome::Completed !== $result->outcome || ! \in_array($result->exitCode, [0, self::FOUND], true)) {
            throw TrivyIncompleteScanException::processDidNotComplete();
        }
        $report = $this->report($this->read());
        $id = $this->image($report);
        [$findings, $inventories] = $this->results($report->Results ?? []);
        // An image without a package inventory Trivy can read was not checked at all: that is not a clean result.
        if ([] === $inventories || (self::FOUND === $result->exitCode) !== ([] !== $findings)) {
            throw TrivyInvalidReportException::invalidInventoryOrExitCode();
        }
        $metadata = Decoded::object($report->Metadata ?? null) ?? throw TrivyInvalidReportException::unsupportedSchemaOrVersion();
        [$release, $ended] = $this->release($metadata);
        if (null !== $release && $ended) {
            // Trivy grades no severity here; unknown always blocks.
            $findings[] = $this->finding('os/' . str_replace(' ', '@', $release), self::END_OF_LIFE, new FindingClassification('unknown'));
        }
        $normalized = $this->admitted($findings);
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

    /** The report Trivy wrote to its file; a missing one, or one too large to read, is refused. */
    private function read(): string
    {
        $output = $this->files->output;
        clearstatcache(true, $output);
        $size = is_file($output) ? filesize($output) : false;
        $this->tooLarge = false !== $size && ($size > self::REPORT_BYTES || ! DocumentFile::fits($size, self::MEMORY_FACTOR));
        $bytes = false === $size || $this->tooLarge ? null : DocumentFile::read($output, self::REPORT_BYTES);
        if (null === $bytes) {
            throw TrivyInvalidReportException::missingOrOversized();
        }

        return $bytes;
    }

    /** The decoded report, once it is a container image report of the declared release. */
    private function report(string $bytes): stdClass
    {
        $report = json_decode($bytes, false, 64, JSON_THROW_ON_ERROR);
        if (! $report instanceof stdClass || 2 !== ($report->SchemaVersion ?? null) || 'container_image' !== ($report->ArtifactType ?? null)
            || ! $this->declared($report->Trivy ?? null) || ! ($report->Metadata ?? null) instanceof stdClass) {
            throw TrivyInvalidReportException::unsupportedSchemaOrVersion();
        }

        return $report;
    }

    /** Whether the report names the declared release as the Trivy that wrote it. */
    private function declared(mixed $tool): bool
    {
        return $tool instanceof stdClass && $this->version === ($tool->Version ?? null);
    }

    /** The ID of the image the report is for, once it is the selected image. */
    private function image(stdClass $report): string
    {
        $metadata = Decoded::object($report->Metadata ?? null);
        $id = Decoded::string($metadata->ImageID ?? null);
        if (null === $id || 1 !== preg_match('/\Asha256:[0-9a-f]{64}\z/', $id) || ! $this->scanned($metadata->RepoDigests ?? null)) {
            throw TrivyInvalidReportException::imageMismatch();
        }

        return $id;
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

        return array_any($digests, fn($digest): bool => \is_string($digest) && str_ends_with($digest, '@sha256:' . $this->image->sha256));
    }

    /**
     * The findings of every package inventory Trivy checked, and the name of each inventory.
     * @return array{list<SecurityFinding>, list<string>}
     */
    private function results(mixed $results): array
    {
        if (! \is_array($results) || ! array_is_list($results)) {
            throw TrivyInvalidReportException::invalidResults();
        }
        $findings = [];
        $inventories = [];
        foreach (array_keys($results) as $position) {
            [$type, $inventory, $vulnerabilities] = $this->inventory($results[$position]);
            $inventories[] = $inventory;
            array_push($findings, ...array_map(fn(mixed $vulnerability): SecurityFinding => $this->vulnerability($type, $vulnerability), $vulnerabilities));
        }

        return [$findings, $inventories];
    }

    /**
     * The type of a package inventory Trivy checked, the name it is listed under, and the vulnerabilities found in it.
     * @return array{string, string, list<mixed>}
     */
    private function inventory(mixed $entry): array
    {
        if (! $entry instanceof stdClass) {
            throw TrivyInvalidReportException::unsupportedResult();
        }
        $class = $entry->Class ?? null;
        $type = $entry->Type ?? null;
        $vulnerabilities = $entry->Vulnerabilities ?? [];
        if (! \in_array($class, ['os-pkgs', 'lang-pkgs'], true) || ! \is_string($type) || '' === $type
            || ! \is_array($vulnerabilities) || ! array_is_list($vulnerabilities)) {
            throw TrivyInvalidReportException::unsupportedResult();
        }

        return [$type, \sprintf('%s (%s)', $this->token($type), $class), $vulnerabilities];
    }

    private function vulnerability(string $type, mixed $vulnerability): SecurityFinding
    {
        $id = $vulnerability instanceof stdClass ? ($vulnerability->VulnerabilityID ?? null) : null;
        $severity = $vulnerability instanceof stdClass ? ($vulnerability->Severity ?? null) : null;
        if (! $vulnerability instanceof stdClass || ! \is_string($id) || ! \is_string($severity) || ! isset(self::SEVERITIES[$severity])) {
            throw TrivyInvalidReportException::invalidVulnerability();
        }

        return $this->finding($this->package($type, $vulnerability), $id, $this->classification($id, self::SEVERITIES[$severity], $vulnerability));
    }

    /** The package a vulnerability is reported for, as a subject: the inventory type, the package name and the installed version. */
    private function package(string $type, stdClass $vulnerability): string
    {
        $name = $vulnerability->PkgName ?? null;
        $installed = $vulnerability->InstalledVersion ?? null;
        if (! \is_string($name) || '' === $name || ! \is_string($installed) || '' === $installed) {
            throw TrivyInvalidReportException::invalidVulnerability();
        }

        return $this->token($type) . '/' . $this->token($name) . '@' . $this->token($installed);
    }

    /** The severity of a vulnerability, its CVE, its first weakness and the CVSS of the source of the severity; Trivy grades no confidence. */
    private function classification(string $id, string $severity, stdClass $vulnerability): FindingClassification
    {
        [$tenths, $vector] = $this->cvss($vulnerability);

        return new FindingClassification(
            $severity,
            cve: 1 === preg_match('/\ACVE-[0-9]{4}-[0-9]{4,16}\z/', $id) ? $id : null,
            cwe: $this->weakness($vulnerability->CweIDs ?? []),
            cvssTenths: $tenths,
            cvssVector: $vector,
        );
    }

    /** The first well-formed CWE identifier Trivy lists for a vulnerability. */
    private function weakness(mixed $weaknesses): ?string
    {
        foreach (Decoded::strings($weaknesses) as $weakness) {
            if (1 === preg_match('/\ACWE-[1-9][0-9]{0,8}\z/', $weakness)) {
                return $weakness;
            }
        }

        return null;
    }

    /**
     * The CVSS of the source Trivy took the severity from, so score and severity never come from two sources.
     * @return array{?int, ?string} Score in tenths and vector; both null when that source gives no version 3 or 4 vector
     */
    private function cvss(stdClass $vulnerability): array
    {
        $entry = $this->source($vulnerability);
        if (! $entry instanceof stdClass) {
            return [null, null];
        }
        foreach ([['V3Vector', 'V3Score'], ['V40Vector', 'V40Score']] as [$vectorField, $scoreField]) {
            $vector = Decoded::string($entry->{$vectorField} ?? null);
            $tenths = $this->tenths($entry->{$scoreField} ?? null);
            if (null !== $vector && 1 === preg_match(self::CVSS, $vector) && null !== $tenths) {
                return [$tenths, $vector];
            }
        }

        return [null, null];
    }

    /** The CVSS entry of the source Trivy took the severity from, when the vulnerability lists one. */
    private function source(stdClass $vulnerability): ?stdClass
    {
        $source = Decoded::string($vulnerability->SeveritySource ?? null);
        $sources = Decoded::object($vulnerability->CVSS ?? null);

        return null === $source || ! $sources instanceof \stdClass ? null : Decoded::object(get_object_vars($sources)[$source] ?? null);
    }

    /** A CVSS base score in tenths, when it is a number from 0 to 10. */
    private function tenths(mixed $score): ?int
    {
        return (\is_int($score) || \is_float($score)) && $score >= 0 && $score <= 10 ? (int) round((float) $score * 10.0) : null;
    }

    /**
     * The distribution release Trivy detected, and whether it no longer receives security fixes. Trivy leaves the
     * record out when it detects no distribution; a record that is there has to be the object Trivy writes.
     * @return array{?string, bool} Null and false when Trivy reports no distribution
     */
    private function release(stdClass $metadata): array
    {
        if (! property_exists($metadata, 'OS')) {
            return [null, false];
        }
        // A record that is no object names no release, so it is refused below like one without names.
        $os = $metadata->OS instanceof stdClass ? $metadata->OS : new stdClass();
        $family = $os->Family ?? null;
        $name = $os->Name ?? null;
        if (! \is_string($family) || '' === $family || ! \is_string($name) || '' === $name) {
            throw TrivyInvalidReportException::invalidOperatingSystem();
        }

        return [$this->token($family) . ' ' . $this->token($name), $this->ended($os)];
    }

    /** Whether the release no longer receives security fixes: Trivy leaves EOSL out while it does, and writes true. */
    private function ended(stdClass $os): bool
    {
        return property_exists($os, 'EOSL') && (Decoded::bool($os->EOSL) ?? throw TrivyInvalidReportException::invalidOperatingSystem());
    }

    /**
     * The findings, normalized, once the archive is still the one measured and they fit one report.
     * @param list<SecurityFinding> $findings
     * @return list<SecurityFinding>
     */
    private function admitted(array $findings): array
    {
        // The archive is measured before the scan: evidence for a file that changed meanwhile would name other bytes.
        if (! $this->image->unchanged()) {
            throw TrivyChangedImageArchiveException::changedDuringScan();
        }
        $normalized = FindingSet::normalize($findings);
        if (\count($normalized) > ProviderScanReport::MAX_FINDINGS) {
            $this->tooLarge = true;

            throw TrivyInvalidReportException::tooManyVulnerabilities();
        }

        return $normalized;
    }

    /** A name Trivy reports, as part of a subject: a byte outside the subject alphabet becomes an underscore. */
    private function token(string $value): string
    {
        return (string) preg_replace('~[^A-Za-z0-9._:/@+\~-]~', '_', $value);
    }

    private function finding(string $subject, string $rule, FindingClassification $classification): SecurityFinding
    {
        return SecurityFindingReader::read([
            'schema_version' => '1.0', 'provider' => self::ID, 'provider_version' => $this->version,
            'provider_sha256' => $this->sha256, 'category' => 'infrastructure', 'subject_kind' => 'package',
            'subject' => $subject, 'line' => null, 'rule' => $rule, 'occurrence' => $rule,
            'severity' => $classification->severity, 'confidence' => $classification->confidence,
            'cve' => $classification->cve, 'cwe' => $classification->cwe,
            'cvss_tenths' => $classification->cvssTenths, 'cvss_vector' => $classification->cvssVector,
        ]);
    }
}
