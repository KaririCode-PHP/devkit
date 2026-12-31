<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/**
 * Projects an existing immutable DependencyReview into its versioned JSON document.
 *
 * @internal
 */
final class DependencyReviewRecord
{
    /** @return array<string, mixed> */
    public static function fields(DependencyReview $review): array
    {
        return [
            'schema_version' => '1.0',
            'subject' => self::subject($review->subject),
            'sbom_sha256' => $review->sbomDigest->digits,
            'toolchain' => $review->toolchain->value,
            'evidence' => $review->evidence instanceof ReviewedEvidence ? [
                'sha256' => $review->evidence->sha256->digits, 'revision' => $review->evidence->revision->digits, 'dirty' => $review->evidence->dirty,
            ] : null,
            'scopes' => self::scopes($review->scopes),
            'packages' => array_map(self::package(...), $review->packages),
            'unresolved' => array_map(self::unresolved(...), $review->unresolved),
            'unmatched_findings' => $review->unmatched,
        ];
    }

    /** @return array<string, string> */
    public static function subject(PackageVersion $subject): array
    {
        return ['name' => $subject->name, 'version' => $subject->version];
    }

    /**
     * @param list<ScopeSummary> $summaries
     * @return array<string, array<string, int|string|null>> By scope
     */
    public static function scopes(array $summaries): array
    {
        $scopes = [];
        foreach ($summaries as $summary) {
            $scopes[$summary->scope->value] = [
                'packages' => $summary->packages,
                'license_identified' => $summary->licenseIdentified,
                'license_unidentified' => $summary->licenseUnidentified,
                'license_missing' => $summary->licenseMissing,
                'packages_with_findings' => $summary->withFindings,
                'audit' => $summary->auditState()->value,
            ];
        }

        return $scopes;
    }

    /** @return array<string, mixed> */
    private static function package(ReviewedPackage $reviewed): array
    {
        $package = $reviewed->package;

        return [
            'name' => $package->identity->name,
            'version' => $package->identity->version,
            'scopes' => array_map(static fn(DependencyScope $scope): string => $scope->value, $package->scopes),
            'license' => $package->licenses->state()->value,
            'licenses' => $package->licenses->identified,
            'unidentified' => $package->licenses->unidentified,
            'findings' => array_map(self::finding(...), $reviewed->findings),
            'unresolved' => $package->unresolved,
        ];
    }

    /** @return array<string, string|null> */
    private static function finding(PackageFinding $finding): array
    {
        return ['provider' => $finding->audit, 'rule' => $finding->rule, 'cve' => $finding->cve, 'severity' => $finding->severity->value];
    }

    /** @return array<string, string> */
    private static function unresolved(UnresolvedRequirement $unresolved): array
    {
        return ['package' => $unresolved->package->name, 'version' => $unresolved->package->version, 'requirement' => $unresolved->requirement];
    }
}
