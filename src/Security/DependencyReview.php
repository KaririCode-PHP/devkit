<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/**
 * What an inventory and a dependency audit say about each locked package: its scope, the licenses it
 * declares and the findings recorded for it. It repeats metadata; it does not judge license compliance,
 * and a package without license data is reported as such, never as acceptable.
 *
 * @phpstan-type Finding array{provider: string, rule: string, cve: string|null, severity: string}
 * @phpstan-type Package array{name: string, version: string, scopes: list<string>, license: 'identified'|'unidentified'|'missing', licenses: list<string>, unidentified: list<string>, findings: list<Finding>, unresolved: list<string>}
 * @phpstan-type Scope array{packages: int, license_identified: int, license_unidentified: int, license_missing: int, packages_with_findings: int|null, audit: string}
 */
final readonly class DependencyReview
{
    /** The provider that audits the lock each scope comes from. */
    private const array AUDIT = [
        'runtime' => ComposerAuditAdapter::PROJECT,
        'development' => ComposerAuditAdapter::PROJECT,
        'toolchain' => ComposerAuditAdapter::TOOLCHAIN,
    ];

    /** Packages a section of the summary lists before it points to the JSON report. */
    private const int LISTED = 100;

    /**
     * @param array{name: string, version: string} $subject
     * @param array{sha256: string, revision: string, dirty: bool}|null $evidence
     * @param array<string, Scope> $scopes
     * @param list<Package> $packages
     * @param list<array{package: string, version: string, requirement: string}> $unresolved
     * @param int $unmatched Audit findings for a package the inventory does not list in that scope
     */
    private function __construct(
        public array $subject,
        public string $sbomDigest,
        public string $toolchain,
        public ?array $evidence,
        public array $scopes,
        public array $packages,
        public array $unresolved,
        public int $unmatched,
    ) {
    }

    /**
     * @param string|null $evidence Evidence JSON of a scan of the same locks; without it no finding is known
     * @throws \InvalidArgumentException when the evidence cannot be read
     */
    public static function create(DependencyInventory $inventory, string $sbomDigest, ?string $evidence): self
    {
        [$context, $audits] = self::audits($evidence);
        $found = self::found($audits);
        [$packages, $matched] = self::packages($inventory, $found);

        return new self(
            ['name' => $inventory->name, 'version' => $inventory->version],
            $sbomDigest,
            $inventory->toolchain,
            $context,
            self::scopes($audits, $packages),
            $packages,
            self::unresolved($inventory),
            self::unmatched($found, $matched),
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'schema_version' => '1.0',
            'subject' => $this->subject,
            'sbom_sha256' => $this->sbomDigest,
            'toolchain' => $this->toolchain,
            'evidence' => $this->evidence,
            'scopes' => $this->scopes,
            'packages' => $this->packages,
            'unresolved' => $this->unresolved,
            'unmatched_findings' => $this->unmatched,
        ];
    }

    public function summary(): string
    {
        $unlicensed = $this->unlicensed();
        $flagged = $this->flagged();
        $lines = [...$this->header(), '', ...$this->scopeTable(), '', $this->declared()];
        $this->section($lines, \sprintf('License not identified: %d package(s)', \count($unlicensed)), $unlicensed);
        $this->section($lines, \sprintf('Packages with findings: %d', \count($flagged)), $flagged);
        $this->section($lines, \sprintf('Unresolved requirements: %d', \count($this->unresolved)), array_map(
            static fn (array $entry): string => \sprintf('  %s %s requires %s, which no locked package satisfies', $entry['package'], $entry['version'], $entry['requirement']),
            $this->unresolved,
        ));
        if ($this->unmatched > 0) {
            $lines[] = '';
            $lines[] = \sprintf('The evidence holds findings for %d package(s) the SBOM does not list in that scope: the two do not describe the same locks.', $this->unmatched);
        }
        $lines[] = '';
        $lines[] = 'This review repeats declared metadata. It is not a statement of license compliance'
            . ([] === $unlicensed ? '.' : \sprintf(': %d package(s) have no identified license.', \count($unlicensed)));

        return implode("\n", $lines) . "\n";
    }

    /** @return list<string> A header and one line for each scope: packages, license states, packages with findings, audit state */
    public function scopeTable(): array
    {
        $lines = [\sprintf('  %-12s %8s %12s %13s %10s %13s  %s', 'SCOPE', 'PACKAGES', 'SPDX LICENSE', 'OTHER LICENSE', 'NO LICENSE', 'WITH FINDINGS', 'DEPENDENCY AUDIT')];
        foreach ($this->scopes as $scope => $summary) {
            $lines[] = \sprintf(
                '  %-12s %8d %12d %13d %10d %13s  %s',
                $scope,
                $summary['packages'],
                $summary['license_identified'],
                $summary['license_unidentified'],
                $summary['license_missing'],
                $summary['packages_with_findings'] ?? '-',
                str_replace('_', ' ', $summary['audit']),
            );
        }

        return $lines;
    }

    /**
     * The scan the evidence comes from, and the report of each dependency audit it holds, by provider.
     * @return array{array{sha256: string, revision: string, dirty: bool}|null, array<string, ProviderScanReport>}
     */
    private static function audits(?string $evidence): array
    {
        if (null === $evidence) {
            return [null, []];
        }
        $declared = SecurityEvidence::declaredContext($evidence);
        $context = ['sha256' => hash('sha256', $evidence), 'revision' => $declared['revision'], 'dirty' => $declared['dirty']];
        $audits = [];
        foreach (SecurityEvidence::reports($evidence) as $report) {
            if (\in_array($report->provider, self::AUDIT, true)) {
                $audits[$report->provider] = $report;
            }
        }

        return [$context, $audits];
    }

    /**
     * The findings of each audit by lowercase package name; an audit that did not complete has none.
     * @param array<string, ProviderScanReport> $audits
     * @return array<string, array<string, list<Finding>>>
     */
    private static function found(array $audits): array
    {
        $found = [];
        foreach ($audits as $provider => $report) {
            $found[$provider] = [];
            foreach (ScanStatus::Complete === $report->status ? $report->findings : [] as $finding) {
                $record = $finding->toArray();
                $found[$provider][strtolower((string) $record['subject'])][] = [
                    'provider' => $provider, 'rule' => (string) $record['rule'],
                    'cve' => \is_string($record['cve']) ? $record['cve'] : null, 'severity' => (string) $record['severity'],
                ];
            }
        }

        return $found;
    }

    /**
     * Each package of the inventory with its license state and the findings of the audit of each lock that holds
     * it. A lock holds one version of a name, which the inventory checks, and an audit speaks once for a package
     * that is in both scopes of the project lock.
     * @param array<string, array<string, list<Finding>>> $found
     * @return array{list<Package>, array<string, array<string, true>>} The packages by name and version, and the names each audit was matched with
     */
    private static function packages(DependencyInventory $inventory, array $found): array
    {
        $packages = [];
        $matched = [];
        foreach ($inventory->packages as $package) {
            $key = strtolower($package['name']);
            $findings = [];
            foreach (self::AUDIT as $scope => $provider) {
                if (\in_array($scope, $package['scopes'], true) && ! isset($matched[$provider][$key])) {
                    $matched[$provider][$key] = true;
                    $findings = [...$findings, ...($found[$provider][$key] ?? [])];
                }
            }
            $packages[] = [
                'name' => $package['name'], 'version' => $package['version'], 'scopes' => $package['scopes'],
                'license' => [] !== $package['unidentified'] ? 'unidentified' : ([] === $package['licenses'] ? 'missing' : 'identified'),
                'licenses' => $package['licenses'], 'unidentified' => $package['unidentified'],
                'findings' => $findings, 'unresolved' => $package['unresolved'],
            ];
        }
        usort($packages, static fn (array $left, array $right): int => [$left['name'], $left['version']] <=> [$right['name'], $right['version']]);

        return [$packages, $matched];
    }

    /**
     * @param array<string, array<string, list<Finding>>> $found
     * @param array<string, array<string, true>> $matched
     * @return int Findings of an audit for a name that no package of its lock has
     */
    private static function unmatched(array $found, array $matched): int
    {
        $unmatched = 0;
        foreach ($found as $provider => $subjects) {
            $unmatched += \count(array_diff_key($subjects, $matched[$provider] ?? []));
        }

        return $unmatched;
    }

    /**
     * @param array<string, ProviderScanReport> $audits
     * @param list<Package> $packages
     * @return array<string, Scope>
     */
    private static function scopes(array $audits, array $packages): array
    {
        $scopes = [];
        foreach (self::AUDIT as $scope => $provider) {
            $report = $audits[$provider] ?? null;
            $audited = null !== $report && ScanStatus::Complete === $report->status;
            $summary = [
                'packages' => 0, 'license_identified' => 0, 'license_unidentified' => 0, 'license_missing' => 0,
                'packages_with_findings' => $audited ? 0 : null, 'audit' => null === $report ? 'not_assessed' : $report->status->value,
            ];
            foreach ($packages as $package) {
                if (! \in_array($scope, $package['scopes'], true)) {
                    continue;
                }
                ++$summary['packages'];
                ++$summary['license_' . $package['license']];
                if (null !== $summary['packages_with_findings'] && \in_array($provider, array_column($package['findings'], 'provider'), true)) {
                    ++$summary['packages_with_findings'];
                }
            }
            $scopes[$scope] = $summary;
        }

        return $scopes;
    }

    /** @return list<array{package: string, version: string, requirement: string}> Those of the project, then those of each package in inventory order */
    private static function unresolved(DependencyInventory $inventory): array
    {
        $unresolved = [];
        foreach ($inventory->unresolved as $requirement) {
            $unresolved[] = ['package' => $inventory->name, 'version' => $inventory->version, 'requirement' => $requirement];
        }
        foreach ($inventory->packages as $package) {
            foreach ($package['unresolved'] as $requirement) {
                $unresolved[] = ['package' => $package['name'], 'version' => $package['version'], 'requirement' => $requirement];
            }
        }

        return $unresolved;
    }

    /** @return list<string> What was reviewed: the project, its inventory and the evidence its findings come from */
    private function header(): array
    {
        return [
            \sprintf('Dependency and license review of %s %s', $this->subject['name'], $this->subject['version']),
            \sprintf('Inventory: %d package(s), toolchain %s; SBOM SHA-256 %s.', \count($this->packages), str_replace('-', ' ', $this->toolchain), $this->sbomDigest),
            null === $this->evidence
                ? 'Findings: no evidence was given, so no finding is known. That is not a clean result.'
                : \sprintf('Findings: evidence of revision %s (%s), SHA-256 %s.', $this->evidence['revision'], $this->evidence['dirty'] ? 'with uncommitted changes' : 'clean', $this->evidence['sha256']),
        ];
    }

    /** Each SPDX license with the number of packages that declare it, the most declared first. */
    private function declared(): string
    {
        $declared = [];
        foreach ($this->packages as $package) {
            foreach (array_unique($package['licenses']) as $license) {
                $declared[$license] = ($declared[$license] ?? 0) + 1;
            }
        }
        uksort($declared, static fn (string $left, string $right): int => [$declared[$right], $left] <=> [$declared[$left], $right]);

        return 'Declared SPDX licenses: ' . ([] === $declared ? 'none' : implode(', ', array_map(
            static fn (string $license, int $count): string => $license . ' ' . $count,
            array_keys($declared),
            $declared,
        )));
    }

    /** @return list<string> A line for each package that declares no license, or a license that is no SPDX identifier */
    private function unlicensed(): array
    {
        $unlicensed = [];
        foreach ($this->packages as $package) {
            if ('missing' === $package['license']) {
                $unlicensed[] = $this->label($package) . ': no license declared';
            } elseif ('unidentified' === $package['license']) {
                $unlicensed[] = $this->label($package) . ': declares "' . implode('", "', $package['unidentified']) . '", not an SPDX identifier';
            }
        }

        return $unlicensed;
    }

    /** @return list<string> A line for each package with findings */
    private function flagged(): array
    {
        $flagged = [];
        foreach ($this->packages as $package) {
            if ([] !== $package['findings']) {
                // A package both locks hold is audited twice; the line names each advisory once.
                $flagged[] = $this->label($package) . ': ' . implode('; ', array_unique(array_map(
                    static fn (array $finding): string => \sprintf('%s (%s%s)', $finding['rule'], $finding['severity'], null === $finding['cve'] ? '' : ', ' . $finding['cve']),
                    $package['findings'],
                )));
            }
        }

        return $flagged;
    }

    /** @param Package $package */
    private function label(array $package): string
    {
        return \sprintf('  %-24s %s %s', implode('+', $package['scopes']), $package['name'], $package['version']);
    }

    /**
     * @param list<string> $lines
     * @param list<string> $entries
     */
    private function section(array &$lines, string $title, array $entries): void
    {
        if ([] === $entries) {
            return;
        }
        $lines[] = '';
        $lines[] = $title;
        array_push($lines, ...\array_slice($entries, 0, self::LISTED));
        if (\count($entries) > self::LISTED) {
            $lines[] = \sprintf('  ... and %d more; the JSON report lists all of them.', \count($entries) - self::LISTED);
        }
    }
}
