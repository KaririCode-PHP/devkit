<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use JsonException;
use KaririCode\Devkit\Core\Decoded;
use KaririCode\Devkit\Exception\IncompleteComposerAuditException;
use KaririCode\Devkit\Exception\InvalidComposerAuditJsonException;
use KaririCode\Devkit\Exception\InvalidComposerAuditReportException;
use KaririCode\Devkit\Exception\UnauditableComposerLockException;
use KaririCode\Devkit\Exception\UnsupportedComposerAuditVersionException;
use KaririCode\Devkit\ValueObject\PackageName;
use KaririCode\Devkit\ValueObject\Sha256;
use stdClass;

/**
 * Runs `composer audit` over one lock file and reads its JSON report into findings: never a description, a URL or the
 * raw output. The project lock and the DevKit toolchain lock are separate providers, so their findings never merge.
 *
 * @internal
 */
final readonly class ComposerAuditAdapter implements ScanProvider
{
    public const string PROJECT = 'composer-audit';
    public const string TOOLCHAIN = 'composer-audit-toolchain';

    /** Composer prints this on stderr, and no report, when the lock lists no package. */
    private const string NO_PACKAGES = 'No packages - skipping audit.';

    /** The largest composer.json that is read: 1 MiB. */
    private const int MANIFEST_BYTES = 1_048_576;

    /** The deepest nesting of a manifest that is decoded. */
    private const int MAX_DEPTH = 64;

    /** The deepest nesting of a report that is decoded. */
    private const int REPORT_DEPTH = 32;

    /** The highest exit status of a process: Composer before 2.8.4 ends with the number of packages, up to this. */
    private const int MAX_EXIT_CODE = 255;

    /**
     * @param string $root Project root; Composer runs there
     * @param bool $toolchain Audit `.kcode/composer.lock`, the resolved toolchain lock, instead of the project lock
     */
    public function __construct(private string $version, private Sha256 $sha256, private string $root, private bool $toolchain = false)
    {
        if (! self::supports($version)) {
            throw UnsupportedComposerAuditVersionException::unsupported();
        }
    }

    /** Stable 2.x releases from 2.8.0, the first with `audit --abandoned`. */
    public static function supports(string $version): bool
    {
        return 1 === preg_match('/\A2\.[0-9]{1,4}\.[0-9]{1,4}\z/', $version) && version_compare($version, '2.8.0', '>=');
    }

    #[\Override]
    public function id(): string
    {
        return $this->toolchain ? self::TOOLCHAIN : self::PROJECT;
    }

    /** The audited lock, relative to the project root. */
    public function lock(): string
    {
        return $this->toolchain ? '.kcode/composer.lock' : 'composer.lock';
    }

    /** A manifest can make Composer report a vulnerable lock as clean, so such a manifest is refused. */
    #[\Override]
    public function refusal(): ?string
    {
        return $this->targetRefusal(false);
    }

    /** Configuration 1.1 additionally refuses a manifest that would override the owner-declared transport. */
    public function governedTransportRefusal(): ?string
    {
        return $this->targetRefusal(true);
    }

    private function targetRefusal(bool $governedTransport): ?string
    {
        $directory = $this->toolchain ? $this->root . '/.kcode' : $this->root;
        $manifest = @file_get_contents($directory . '/composer.json', false, null, 0, self::MANIFEST_BYTES + 1);
        if (false === $manifest || \strlen($manifest) > self::MANIFEST_BYTES || ! is_file($directory . '/composer.lock')) {
            return $this->toolchain
                ? 'The toolchain lock is missing: .kcode/composer.json and .kcode/composer.lock are required; run kcode init first.'
                : 'A composer.json of at most 1 MiB and a composer.lock are required in the project root.';
        }

        return $this->manifestRefusal($manifest, $governedTransport);
    }

    /** Why the manifest could change what the audit reports, or null when it cannot. */
    private function manifestRefusal(string $manifest, bool $governedTransport): ?string
    {
        try {
            $project = json_decode($manifest, false, self::MAX_DEPTH, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return 'The audited composer.json is not a valid JSON object.';
        }
        if (! $project instanceof stdClass) {
            return 'The audited composer.json is not a valid JSON object.';
        }
        $config = $project->config ?? new stdClass();
        if (! $config instanceof stdClass || property_exists($config, 'audit') || property_exists($config, 'policy')) {
            return 'The audited composer.json sets config.audit or config.policy; custom audit policies are not supported.';
        }

        return $this->additionalManifestRefusal($project, $config, $governedTransport);
    }

    private function additionalManifestRefusal(stdClass $project, stdClass $config, bool $governedTransport): ?string
    {
        if ($governedTransport && $this->unsafeManifestTransport($project, $config)) {
            return 'The audited composer.json overrides secure transport or certificate authority settings.';
        }
        if ($this->disablesPackagist($project->repositories ?? null)) {
            return 'The audited composer.json disables packagist.org; advisory coverage cannot be established.';
        }

        return null;
    }

    private function unsafeManifestTransport(stdClass $project, stdClass $config): bool
    {
        return $this->unsafeTransport($config) || $this->unsafeRepositoryTransport($project->repositories ?? null);
    }

    private function unsafeTransport(stdClass $config): bool
    {
        return (property_exists($config, 'secure-http') && true !== $config->{'secure-http'})
            || (property_exists($config, 'disable-tls') && false !== $config->{'disable-tls'})
            || property_exists($config, 'cafile') || property_exists($config, 'capath');
    }

    private function unsafeRepositoryTransport(mixed $repositories): bool
    {
        if (! $repositories instanceof stdClass && ! \is_array($repositories)) {
            return false;
        }

        return array_any((array) $repositories, $this->unsafeRepository(...));
    }

    private function unsafeRepository(mixed $repository): bool
    {
        if (! $repository instanceof stdClass || ! property_exists($repository, 'options')) {
            return false;
        }
        $options = Decoded::object($repository->options);
        if (! $options instanceof stdClass) {
            return true;
        }
        // Repository stream options are another source of transport settings.
        $ssl = Decoded::object($options->ssl ?? new stdClass());
        $http = Decoded::object($options->http ?? new stdClass());

        return ! $ssl instanceof stdClass || ! $http instanceof stdClass || $this->unsafeSsl($ssl) || property_exists($http, 'proxy');
    }

    private function unsafeSsl(stdClass $ssl): bool
    {
        return (property_exists($ssl, 'verify_peer') && true !== $ssl->verify_peer)
            || (property_exists($ssl, 'verify_peer_name') && true !== $ssl->verify_peer_name)
            || (property_exists($ssl, 'allow_self_signed') && false !== $ssl->allow_self_signed)
            || array_any(['cafile', 'capath', 'peer_name', 'peer_fingerprint'], static fn(string $key): bool => property_exists($ssl, $key));
    }

    #[\Override]
    public function arguments(): array
    {
        if (null !== $this->refusal()) {
            throw UnauditableComposerLockException::targetRefused();
        }
        $arguments = ['audit', '--locked', '--format=json', '--abandoned=fail', '--no-plugins', '--no-scripts', '--no-interaction', '--no-ansi'];

        return $this->toolchain ? [...$arguments, '--working-dir=.kcode'] : $arguments;
    }

    #[\Override]
    public function normalize(BoundedResult $result): array
    {
        if (ExecutionOutcome::Completed !== $result->outcome || null === $result->exitCode) {
            throw IncompleteComposerAuditException::processDidNotComplete();
        }
        if (0 === $result->exitCode && '' === $result->stdout && self::NO_PACKAGES === trim($result->stderr)) {
            return [];
        }
        if ('' !== trim($result->stderr)) {
            throw InvalidComposerAuditReportException::diagnosticOutputPresent();
        }
        $report = $this->report($result->stdout);
        $advisories = $this->map($report->advisories);
        $findings = $this->advisories($advisories);
        $abandoned = $this->map($report->abandoned);
        $findings = [...$findings, ...$this->abandoned($abandoned)];
        if ($result->exitCode !== $this->expectedExit(\count($advisories), \count($abandoned))) {
            throw InvalidComposerAuditReportException::exitStatusContradictsReport();
        }

        return FindingSet::normalize($findings);
    }

    /** The decoded report, once it holds its advisories and abandoned packages, and nothing that hides one. */
    private function report(string $stdout): stdClass
    {
        try {
            $report = Decoded::object(json_decode($stdout, associative: false, depth: self::REPORT_DEPTH, flags: JSON_THROW_ON_ERROR));
        } catch (JsonException $failure) {
            throw InvalidComposerAuditJsonException::decodingFailed($failure);
        }
        if (! $report instanceof \stdClass || ! property_exists($report, 'advisories') || ! property_exists($report, 'abandoned')) {
            throw InvalidComposerAuditReportException::missingRequiredSections();
        }
        $fields = get_object_vars($report);
        foreach (array_keys($fields) as $key) {
            if (! \in_array($key, ['advisories', 'abandoned'], true) && (! \in_array($key, ['ignored-advisories', 'unreachable-repositories', 'filter', 'cooldown'], true) || ! $this->emptyMap($fields[$key]))) {
                throw InvalidComposerAuditReportException::unsupportedReportSections();
            }
        }

        return $report;
    }

    /**
     * @param array<string, mixed> $advisories The advisory list of each package
     * @return list<SecurityFinding>
     */
    private function advisories(array $advisories): array
    {
        $findings = [];
        foreach ($advisories as $package => $entries) {
            if (! \is_array($entries) || [] === $entries) {
                throw InvalidComposerAuditReportException::invalidAdvisoryList();
            }
            array_push($findings, ...array_values(array_map(fn(mixed $advisory): SecurityFinding => $this->advisory($package, $advisory), $entries)));
        }

        return $findings;
    }

    private function advisory(string $package, mixed $advisory): SecurityFinding
    {
        $id = $advisory instanceof stdClass ? Decoded::string($advisory->advisoryId ?? null) : null;
        if (! $advisory instanceof stdClass || ($advisory->packageName ?? null) !== $package || null === $id) {
            throw InvalidComposerAuditReportException::invalidAdvisoryIdentity();
        }
        $severity = $this->severity($advisory->severity ?? null);
        $cve = $this->cve($advisory->cve ?? null);

        return $this->finding($package, $id, new FindingClassification($severity, cve: $cve));
    }

    /** Composer grades an advisory from low to critical; any other grade is unknown. */
    private function severity(mixed $declared): Severity
    {
        $severity = Severity::tryFrom(Decoded::string($declared) ?? '');

        return null === $severity || Severity::Info === $severity ? Severity::Unknown : $severity;
    }

    /** The CVE an advisory names, if any; anything but a CVE identifier is refused. */
    private function cve(mixed $declared): ?CveId
    {
        if (null === $declared) {
            return null;
        }

        return CveId::tryFrom(\is_string($declared) ? $declared : '') ?? throw InvalidComposerAuditReportException::invalidAdvisoryCve();
    }

    /**
     * @param array<string, mixed> $abandoned The replacement Composer names for each abandoned package, if any
     * @return list<SecurityFinding>
     */
    private function abandoned(array $abandoned): array
    {
        $findings = [];
        foreach ($abandoned as $package => $replacement) {
            if (null !== $replacement && ! \is_string($replacement)) {
                throw InvalidComposerAuditReportException::invalidAbandonedPackage();
            }
            $findings[] = $this->finding($package, 'composer-abandoned', new FindingClassification(Severity::Unknown));
        }

        return $findings;
    }

    /**
     * Exit status Composer documents for a report, as observed on real 2.8.0–2.11.3 binaries:
     * affected package count up to 2.8.3, a 1/2 bitmask from 2.8.4 and 0/1 from 2.10.0.
     */
    private function expectedExit(int $vulnerablePackages, int $abandonedPackages): int
    {
        if (version_compare($this->version, '2.10.0', '>=')) {
            return 0 === $vulnerablePackages + $abandonedPackages ? 0 : 1;
        }
        if (version_compare($this->version, '2.8.4', '>=')) {
            return (0 === $vulnerablePackages ? 0 : 1) | (0 === $abandonedPackages ? 0 : 2);
        }

        return min(self::MAX_EXIT_CODE, $vulnerablePackages + $abandonedPackages);
    }

    /** Composer accepts `"packagist.org": false` as a map entry or as a one-key list entry; `packagist` is the legacy name. */
    private function disablesPackagist(mixed $repositories): bool
    {
        if (! $repositories instanceof stdClass && ! \is_array($repositories)) {
            return false;
        }
        $entries = (array) $repositories;

        return array_any(array_keys($entries), fn(int|string $name): bool => $this->disablesByEntry($name, $entries[$name]));
    }

    /** Whether one entry of the repositories sets packagist.org, or its legacy name, to false. */
    private function disablesByEntry(int|string $name, mixed $repository): bool
    {
        $entry = $repository instanceof stdClass ? (array) $repository : [$name => $repository];

        return array_any(array_keys($entry), static fn(int|string $key): bool => false === $entry[$key] && \in_array($key, ['packagist.org', 'packagist'], true));
    }

    private function emptyMap(mixed $value): bool
    {
        return [] === $value || ($value instanceof stdClass && [] === get_object_vars($value));
    }

    /** @return array<string, mixed> */
    private function map(mixed $value): array
    {
        if ($this->emptyMap($value)) {
            return [];
        }
        if (! $value instanceof stdClass) {
            throw InvalidComposerAuditReportException::invalidAuditMap();
        }
        $entries = (array) $value;
        // The array cast turns a numeric JSON object name into an integer key; reject it as a package name.
        foreach (array_keys($entries) as $package) {
            if (! \is_string($package) || ! PackageName::tryFrom($package) instanceof PackageName) {
                throw InvalidComposerAuditReportException::invalidPackageName();
            }
        }

        return Decoded::map($entries) ?? [];
    }

    private function finding(string $package, string $rule, FindingClassification $classification): SecurityFinding
    {
        return new SecurityFinding(
            provider: $this->id(),
            providerVersion: $this->version,
            providerSha256: $this->sha256,
            category: FindingCategory::Sca,
            subjectKind: SubjectKind::Package,
            subject: $package,
            line: null,
            rule: $rule,
            occurrence: $rule,
            classification: $classification,
        );
    }
}
