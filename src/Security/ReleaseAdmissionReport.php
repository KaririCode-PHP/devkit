<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/**
 * Projects an existing immutable ReleaseAdmission into its versioned JSON document.
 *
 * @internal
 */
final class ReleaseAdmissionReport
{
    /** @return array<string, mixed> */
    public static function record(ReleaseAdmission $admission): array
    {
        return [
            'schema_version' => '1.0',
            'result' => $admission->result,
            'artifact' => $admission->artifact,
            'expected' => $admission->expected,
            'controls' => $admission->controls,
            'provenance' => $admission->provenance,
            'evidence' => $admission->evidence,
            'inventory' => $admission->review instanceof DependencyReview ? [
                'sbom_sha256' => $admission->review->sbomDigest,
                'subject' => $admission->review->subject,
                'toolchain' => $admission->review->toolchain,
                'scopes' => $admission->review->scopes,
                'unresolved_requirements' => \count($admission->review->unresolved),
                'unmatched_findings' => $admission->review->unmatched,
            ] : null,
        ];
    }
}
