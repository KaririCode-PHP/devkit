<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/**
 * Projects an existing immutable DependencyReview into its versioned JSON document.
 *
 * @internal
 */
final class DependencyReviewReport
{
    /** @return array<string, mixed> */
    public static function record(DependencyReview $review): array
    {
        return [
            'schema_version' => '1.0',
            'subject' => $review->subject,
            'sbom_sha256' => $review->sbomDigest,
            'toolchain' => $review->toolchain,
            'evidence' => $review->evidence,
            'scopes' => $review->scopes,
            'packages' => $review->packages,
            'unresolved' => $review->unresolved,
            'unmatched_findings' => $review->unmatched,
        ];
    }
}
