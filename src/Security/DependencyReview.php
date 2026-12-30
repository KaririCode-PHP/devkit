<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use KaririCode\Devkit\ValueObject\Sha256;

/**
 * What an inventory and a dependency audit say about each locked package: its scope, the licenses it
 * declares and the findings recorded for it. It repeats metadata; it does not judge license compliance,
 * and a package without license data is reported as such, never as acceptable.
 *
 * @internal
 */
final readonly class DependencyReview
{
    /** Packages a section of the summary lists before it points to the JSON report. */
    private const int LISTED = 100;

    /**
     * @param PackageVersion $subject The project the inventory describes
     * @param ReviewedEvidence|null $evidence Null when no evidence was given: no finding is known then
     * @param list<ScopeSummary> $scopes One for each scope
     * @param list<ReviewedPackage> $packages By name and version
     * @param list<UnresolvedRequirement> $unresolved Those of the project, then those of each package in inventory order
     * @param int $unmatched Audit findings for a package the inventory does not list in that scope
     */
    private function __construct(
        public PackageVersion $subject,
        public Sha256 $sbomDigest,
        public ToolchainInventory $toolchain,
        public ?ReviewedEvidence $evidence,
        public array $scopes,
        public array $packages,
        public array $unresolved,
        public int $unmatched,
    ) {}

    /**
     * @param string|null $evidence Evidence JSON of a scan of the same locks; without it no finding is known
     * @throws \InvalidArgumentException when the evidence cannot be read
     */
    public static function create(DependencyInventory $inventory, Sha256 $sbomDigest, ?string $evidence): self
    {
        $source = self::source($evidence);
        $audits = self::audits($evidence);
        $found = array_map(self::found(...), $audits);
        $packages = self::packages($inventory, $found);

        return new self(
            $inventory->subject,
            $sbomDigest,
            $inventory->toolchain,
            $source,
            array_map(static fn(DependencyScope $scope): ScopeSummary => self::summarize($scope, $packages, $audits[$scope->audit()] ?? null), DependencyScope::cases()),
            $packages,
            self::unresolved($inventory),
            self::unmatched($inventory, $found),
        );
    }

    public function summary(): string
    {
        $unlicensed = $this->unlicensed();
        $flagged = $this->flagged();
        $lines = [...$this->header(), '', ...$this->scopeTable(), '', $this->declared()];
        $this->section($lines, \sprintf('License not identified: %d package(s)', \count($unlicensed)), $unlicensed);
        $this->section($lines, \sprintf('Packages with findings: %d', \count($flagged)), $flagged);
        $this->section($lines, \sprintf('Unresolved requirements: %d', \count($this->unresolved)), array_map(
            static fn(UnresolvedRequirement $entry): string => \sprintf('  %s %s requires %s, which no locked package satisfies', $entry->package->name, $entry->package->version, $entry->requirement),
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
        foreach ($this->scopes as $summary) {
            $lines[] = \sprintf(
                '  %-12s %8d %12d %13d %10d %13s  %s',
                $summary->scope->value,
                $summary->packages,
                $summary->licenseIdentified,
                $summary->licenseUnidentified,
                $summary->licenseMissing,
                $summary->withFindings ?? '-',
                str_replace('_', ' ', $summary->auditState()->value),
            );
        }

        return $lines;
    }

    /** The scan the evidence comes from. */
    private static function source(?string $evidence): ?ReviewedEvidence
    {
        if (null === $evidence) {
            return null;
        }
        $source = SecurityEvidence::declaredContext($evidence)->source;

        return new ReviewedEvidence(Sha256::of($evidence), $source->revision, $source->dirty);
    }

    /** @return array<string, ProviderScanReport> The report of each dependency audit the evidence holds, by provider */
    private static function audits(?string $evidence): array
    {
        $known = array_map(static fn(DependencyScope $scope): string => $scope->audit(), DependencyScope::cases());
        $audits = [];
        foreach (null === $evidence ? [] : SecurityEvidence::reports($evidence) as $report) {
            if (\in_array($report->provider, $known, true)) {
                $audits[$report->provider] = $report;
            }
        }

        return $audits;
    }

    /** @return array<string, list<PackageFinding>> The findings of an audit by lowercase package name; none when it did not complete */
    private static function found(ProviderScanReport $audit): array
    {
        $found = [];
        foreach (ScanStatus::Complete === $audit->status ? $audit->findings : [] as $finding) {
            $found[strtolower($finding->subject)][] = new PackageFinding($audit->provider, $finding->rule, $finding->classification->cve?->id, $finding->classification->severity);
        }

        return $found;
    }

    /**
     * Each package of the inventory with the findings of the audit of each lock that holds it. A lock holds one
     * version of a name, which the inventory checks, so a name is enough to tell which package a finding is for.
     * @param array<string, array<string, list<PackageFinding>>> $found By provider and lowercase package name
     * @return list<ReviewedPackage> By name and version
     */
    private static function packages(DependencyInventory $inventory, array $found): array
    {
        $packages = array_map(static function (InventoriedPackage $package) use ($found): ReviewedPackage {
            $name = strtolower($package->identity->name);

            return new ReviewedPackage($package, array_merge(...array_map(static fn(string $audit): array => $found[$audit][$name] ?? [], $package->audits())));
        }, $inventory->packages);
        usort($packages, static fn(ReviewedPackage $left, ReviewedPackage $right): int => [$left->package->identity->name, $left->package->identity->version]
            <=> [$right->package->identity->name, $right->package->identity->version]);

        return $packages;
    }

    /**
     * @param array<string, array<string, list<PackageFinding>>> $found By provider and lowercase package name
     * @return int How many names an audit has findings for that no package of its lock has
     */
    private static function unmatched(DependencyInventory $inventory, array $found): int
    {
        foreach ($inventory->packages as $package) {
            foreach ($package->audits() as $audit) {
                unset($found[$audit][strtolower($package->identity->name)]);
            }
        }

        return array_sum(array_map(\count(...), $found));
    }

    /**
     * @param list<ReviewedPackage> $packages
     * @param ProviderScanReport|null $audit The audit of the lock of the scope; null when the evidence holds none
     */
    private static function summarize(DependencyScope $scope, array $packages, ?ProviderScanReport $audit): ScopeSummary
    {
        $held = array_filter($packages, static fn(ReviewedPackage $reviewed): bool => \in_array($scope, $reviewed->package->scopes, true));
        $licensed = static fn(LicenseState $state): int => \count(array_filter($held, static fn(ReviewedPackage $reviewed): bool => $state === $reviewed->package->licenses->state()));
        $flagged = array_filter($held, static fn(ReviewedPackage $reviewed): bool => array_any($reviewed->findings, static fn(PackageFinding $finding): bool => $scope->audit() === $finding->audit));

        return new ScopeSummary(
            scope: $scope,
            packages: \count($held),
            licenseIdentified: $licensed(LicenseState::Identified),
            licenseUnidentified: $licensed(LicenseState::Unidentified),
            licenseMissing: $licensed(LicenseState::Missing),
            withFindings: ScanStatus::Complete === $audit?->status ? \count($flagged) : null,
            audit: $audit?->status,
        );
    }

    /** @return list<UnresolvedRequirement> Those of the project, then those of each package in inventory order */
    private static function unresolved(DependencyInventory $inventory): array
    {
        $unresolved = [];
        foreach ($inventory->unresolved as $requirement) {
            $unresolved[] = new UnresolvedRequirement($inventory->subject, $requirement);
        }
        foreach ($inventory->packages as $package) {
            foreach ($package->unresolved as $requirement) {
                $unresolved[] = new UnresolvedRequirement($package->identity, $requirement);
            }
        }

        return $unresolved;
    }

    /** @return list<string> What was reviewed: the project, its inventory and the evidence its findings come from */
    private function header(): array
    {
        return [
            \sprintf('Dependency and license review of %s %s', $this->subject->name, $this->subject->version),
            \sprintf('Inventory: %d package(s), toolchain %s; SBOM SHA-256 %s.', \count($this->packages), $this->toolchain->label(), $this->sbomDigest->digits),
            $this->evidence instanceof ReviewedEvidence
                ? \sprintf('Findings: evidence of revision %s (%s), SHA-256 %s.', $this->evidence->revision->digits, $this->evidence->dirty ? 'with uncommitted changes' : 'clean', $this->evidence->sha256->digits)
                : 'Findings: no evidence was given, so no finding is known. That is not a clean result.',
        ];
    }

    /** Each SPDX license with the number of packages that declare it, the most declared first. */
    private function declared(): string
    {
        $declared = [];
        foreach ($this->packages as $reviewed) {
            foreach (array_unique($reviewed->package->licenses->identified) as $license) {
                $declared[$license] = ($declared[$license] ?? 0) + 1;
            }
        }
        uksort($declared, static fn(string $left, string $right): int => [$declared[$right], $left] <=> [$declared[$left], $right]);

        return 'Declared SPDX licenses: ' . ([] === $declared ? 'none' : implode(', ', array_map(
            static fn(string $license, int $count): string => $license . ' ' . $count,
            array_keys($declared),
            $declared,
        )));
    }

    /** @return list<string> A line for each package that declares no license, or a license that is no SPDX identifier */
    private function unlicensed(): array
    {
        $unlicensed = [];
        foreach ($this->packages as $reviewed) {
            $licenses = $reviewed->package->licenses;
            if (LicenseState::Missing === $licenses->state()) {
                $unlicensed[] = $this->label($reviewed->package) . ': no license declared';
            } elseif (LicenseState::Unidentified === $licenses->state()) {
                $unlicensed[] = $this->label($reviewed->package) . ': declares "' . implode('", "', $licenses->unidentified) . '", not an SPDX identifier';
            }
        }

        return $unlicensed;
    }

    /** @return list<string> A line for each package with findings */
    private function flagged(): array
    {
        $flagged = [];
        foreach ($this->packages as $reviewed) {
            if ([] !== $reviewed->findings) {
                // A package both locks hold is audited twice; the line names each advisory once.
                $flagged[] = $this->label($reviewed->package) . ': ' . implode('; ', array_unique(array_map(
                    static fn(PackageFinding $finding): string => \sprintf('%s (%s%s)', $finding->rule, $finding->severity->value, null === $finding->cve ? '' : ', ' . $finding->cve),
                    $reviewed->findings,
                )));
            }
        }

        return $flagged;
    }

    private function label(InventoriedPackage $package): string
    {
        $scopes = array_map(static fn(DependencyScope $scope): string => $scope->value, $package->scopes);

        return \sprintf('  %-24s %s %s', implode('+', $scopes), $package->identity->name, $package->identity->version);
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
