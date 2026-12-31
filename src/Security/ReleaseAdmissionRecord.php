<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/**
 * Projects an existing immutable ReleaseAdmission into its versioned JSON document.
 *
 * @internal
 */
final class ReleaseAdmissionRecord
{
    /** @return array<string, mixed> */
    public static function fields(ReleaseAdmission $admission): array
    {
        $evidence = $admission->evidence;
        $review = $admission->review;

        return [
            'schema_version' => '1.0',
            'result' => $admission->result->value,
            'artifact' => ['name' => $admission->artifact->name, 'sha256' => $admission->artifact->file?->sha256->digits, 'bytes' => $admission->artifact->file?->bytes],
            'expected' => self::expected($admission->expected),
            'controls' => array_map(self::control(...), $admission->controls),
            'provenance' => self::provenance($admission->provenance),
            'evidence' => $evidence instanceof VerifiedEvidence ? ['sha256' => $evidence->sha256->digits, 'findings' => $evidence->findings, 'blocking' => $evidence->blocking] : null,
            'inventory' => $review instanceof DependencyReview ? [
                'sbom_sha256' => $review->sbomDigest->digits,
                'subject' => DependencyReviewRecord::subject($review->subject),
                'toolchain' => $review->toolchain->value,
                'scopes' => DependencyReviewRecord::scopes($review->scopes),
                'unresolved_requirements' => \count($review->unresolved),
                'unmatched_findings' => $review->unmatched,
            ] : null,
        ];
    }

    /** @return array<string, string> */
    private static function expected(ExpectedBuild $expected): array
    {
        return ['repository' => $expected->repository, 'revision' => $expected->revision->digits, 'ref' => $expected->ref, 'workflow' => $expected->workflow];
    }

    /** @return array<string, string|null> */
    private static function control(ReleaseControl $control): array
    {
        return ['id' => $control->id->value, 'status' => $control->reason->status()->value, 'reason' => $control->reason->value, 'remediation' => $control->reason->remediation()];
    }

    /** @return array<string, mixed> */
    private static function provenance(ProvenanceEvidence $provenance): array
    {
        $attested = $provenance->verification?->attested;

        return [
            'tool_sha256' => $provenance->toolSha256->digits,
            'bundle_sha256' => $provenance->bundleSha256?->digits,
            'attested' => $attested instanceof AttestedBuild
                ? ['revision' => $attested->revision?->digits, 'ref' => $attested->ref, 'signer' => $attested->signer, 'run' => $attested->run]
                : null,
        ];
    }
}
