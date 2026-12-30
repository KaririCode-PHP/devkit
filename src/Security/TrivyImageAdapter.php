<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use KaririCode\Devkit\Core\Decoded;
use KaririCode\Devkit\Core\Pattern;
use KaririCode\Devkit\Exception\TrivyChangedImageArchiveException;
use KaririCode\Devkit\Exception\TrivyIncompleteScanException;
use KaririCode\Devkit\Exception\TrivyInvalidReportException;
use KaririCode\Devkit\Exception\TrivyUnauditableImageException;
use KaririCode\Devkit\Exception\TrivyUnsupportedVersionException;
use KaririCode\Devkit\ValueObject\Sha256;
use stdClass;

/**
 * Runs the vulnerability scan of Trivy over one selected container image and reads its report into findings. The image
 * is a registry reference read from the registry, without a container engine, or an image archive. Only the package,
 * its version, the vulnerability identifier and its classification are kept: never a title, a description or a link.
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

    /**
     * Largest report that is read. Trivy writes 3.3 to 5.3 kilobytes for each vulnerability, most of it advisory
     * text, so the report of an ordinary image is larger than one bounded run may print: Trivy writes it to a
     * file. This size holds the findings one provider report may hold.
     */
    private const int REPORT_BYTES = 67_108_864;

    /** The deepest nesting that is decoded. */
    private const int MAX_DEPTH = 64;

    /** The highest CVSS base score. */
    private const int MAX_SCORE = 10;

    /**
     * Memory reserved for reading and decoding a report, as a multiple of its size. The Trivy 0.77.0 reports of
     * five public images, of 2,746 to 15,273 vulnerabilities, took 3.3 to 3.8 times their size.
     */
    private const int MEMORY_FACTOR = 5;

    private ?InspectedImage $inspected = null;
    private bool $tooLarge = false;

    public function __construct(
        private readonly string $version,
        private readonly Sha256 $sha256,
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

        return false === $mode || new FileMode($mode)->isShared()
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
        $inventories = $this->inventories($report->Results ?? []);
        $findings = array_merge(...array_map(static fn(ImageInventory $inventory): array => $inventory->findings, $inventories));
        // An image without a package inventory Trivy can read was not checked at all: that is not a clean result.
        if ([] === $inventories || (self::FOUND === $result->exitCode) !== ([] !== $findings)) {
            throw TrivyInvalidReportException::invalidInventoryOrExitCode();
        }
        $metadata = Decoded::object($report->Metadata ?? null) ?? throw TrivyInvalidReportException::unsupportedSchemaOrVersion();
        $release = $this->release($metadata);
        if ($release instanceof DistributionRelease && $release->ended) {
            // Trivy grades no severity here; unknown always blocks.
            $findings[] = $this->finding('os/' . str_replace(' ', '@', $release->name), self::END_OF_LIFE, new FindingClassification(Severity::Unknown));
        }
        $normalized = $this->admitted($findings);
        $names = array_values(array_unique(array_map(static fn(ImageInventory $inventory): string => $inventory->name, $inventories)));
        sort($names, SORT_STRING);
        $this->inspected = new InspectedImage($id, $release, $names);

        return $normalized;
    }

    /** What Trivy said it scanned, once a report was admitted. Null before that, and after a report that was not admitted. */
    public function inspected(): ?InspectedImage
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
        $report = json_decode($bytes, false, self::MAX_DEPTH, JSON_THROW_ON_ERROR);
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

        return array_any($digests, fn($digest): bool => \is_string($digest) && str_ends_with($digest, '@sha256:' . $this->image->sha256->digits));
    }

    /** @return list<ImageInventory> Every package inventory Trivy checked, in the order of the report */
    private function inventories(mixed $results): array
    {
        if (! \is_array($results) || ! array_is_list($results)) {
            throw TrivyInvalidReportException::invalidResults();
        }

        return array_map($this->inventory(...), $results);
    }

    private function inventory(mixed $entry): ImageInventory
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

        return new ImageInventory(
            \sprintf('%s (%s)', $this->token($type), $class),
            array_map(fn(mixed $vulnerability): SecurityFinding => $this->vulnerability($type, $vulnerability), $vulnerabilities),
        );
    }

    private function vulnerability(string $type, mixed $vulnerability): SecurityFinding
    {
        $id = $vulnerability instanceof stdClass ? ($vulnerability->VulnerabilityID ?? null) : null;
        if (! $vulnerability instanceof stdClass || ! \is_string($id)) {
            throw TrivyInvalidReportException::invalidVulnerability();
        }
        $severity = $this->severity($vulnerability->Severity ?? null);

        return $this->finding($this->package($type, $vulnerability), $id, $this->classification($id, $severity, $vulnerability));
    }

    private function severity(mixed $declared): Severity
    {
        return match ($declared) {
            'UNKNOWN' => Severity::Unknown,
            'LOW' => Severity::Low,
            'MEDIUM' => Severity::Medium,
            'HIGH' => Severity::High,
            'CRITICAL' => Severity::Critical,
            default => throw TrivyInvalidReportException::invalidVulnerability(),
        };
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
    private function classification(string $id, Severity $severity, stdClass $vulnerability): FindingClassification
    {
        return new FindingClassification(
            $severity,
            cve: 1 === preg_match('/\ACVE-[0-9]{4}-[0-9]{4,16}\z/', $id) ? $id : null,
            cwe: $this->weakness($vulnerability->CweIDs ?? []),
            cvss: $this->cvss($vulnerability),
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
     * The CVSS of the source Trivy took the severity from, so score and severity never come from two sources. Null
     * when that source gives no version 3 or 4 vector with its score.
     */
    private function cvss(stdClass $vulnerability): ?CvssRating
    {
        $entry = $this->source($vulnerability);
        if (! $entry instanceof stdClass) {
            return null;
        }
        foreach ([['V3Vector', 'V3Score'], ['V40Vector', 'V40Score']] as [$vectorField, $scoreField]) {
            $vector = Decoded::string($entry->{$vectorField} ?? null);
            $tenths = $this->tenths($entry->{$scoreField} ?? null);
            if (null !== $vector && 1 === preg_match(CvssRating::VECTOR, $vector) && null !== $tenths) {
                return new CvssRating($vector, $tenths);
            }
        }

        return null;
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
        return (\is_int($score) || \is_float($score)) && $score >= 0 && $score <= self::MAX_SCORE ? (int) round((float) $score * 10.0) : null;
    }

    /**
     * The distribution release Trivy detected. Trivy leaves the record out when it detects no distribution; a
     * record that is there has to be the object Trivy writes.
     */
    private function release(stdClass $metadata): ?DistributionRelease
    {
        if (! property_exists($metadata, 'OS')) {
            return null;
        }
        // A record that is no object names no release, so it is refused below like one without names.
        $os = $metadata->OS instanceof stdClass ? $metadata->OS : new stdClass();
        $family = $os->Family ?? null;
        $name = $os->Name ?? null;
        if (! \is_string($family) || '' === $family || ! \is_string($name) || '' === $name) {
            throw TrivyInvalidReportException::invalidOperatingSystem();
        }

        return new DistributionRelease($this->token($family) . ' ' . $this->token($name), $this->ended($os));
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
        return Pattern::replace('~[^A-Za-z0-9._:/@+\~-]~', '_', $value);
    }

    private function finding(string $subject, string $rule, FindingClassification $classification): SecurityFinding
    {
        return new SecurityFinding(
            provider: self::ID,
            providerVersion: $this->version,
            providerSha256: $this->sha256,
            category: FindingCategory::Infrastructure,
            subjectKind: SubjectKind::Package,
            subject: $subject,
            line: null,
            rule: $rule,
            occurrence: $rule,
            classification: $classification,
        );
    }
}
