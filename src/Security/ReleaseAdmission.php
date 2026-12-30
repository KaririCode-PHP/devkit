<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use InvalidArgumentException;
use KaririCode\Devkit\ValueObject\Sha256;

/**
 * Decides whether one artifact may be released: its bytes against the checksum, its attestation against the expected
 * source, and the scan evidence and dependency inventory of that source. It composes results it is handed and runs
 * nothing. A control that could not be evaluated is incomplete, never passed.
 *
 * @internal
 */
final readonly class ReleaseAdmission
{
    /**
     * @param list<ReleaseControl> $controls
     * @param VerifiedEvidence|null $evidence Null unless the evidence verified
     * @param DependencyReview|null $review Null unless the SBOM was admitted
     */
    private function __construct(
        public ReleaseVerdict $result,
        public ReleaseArtifact $artifact,
        public ExpectedBuild $expected,
        public array $controls,
        public ProvenanceEvidence $provenance,
        public ?VerifiedEvidence $evidence,
        public ?DependencyReview $review,
    ) {}

    public static function evaluate(ReleaseArtifact $artifact, ExpectedBuild $expected, ReleaseRecords $records): self
    {
        $inventory = self::inventory($records->sbom);
        $judgment = $records->evidence->judge($expected, $inventory);
        // Only evidence that verified says anything about the packages of the inventory.
        $evidence = $judgment->evidence instanceof VerifiedEvidence ? $records->evidence->bytes : null;
        $review = null !== $records->sbom && $inventory instanceof DependencyInventory ? DependencyReview::create($inventory, Sha256::of($records->sbom), $evidence) : null;
        $unverified = $artifact->file instanceof ArtifactFile ? ReleaseReason::BundleMissing : ReleaseReason::ArtifactUnreadable;
        $controls = [
            new ReleaseControl(ReleaseControlId::ArtifactIntegrity, self::integrity($artifact, $records->checksum)),
            new ReleaseControl(ReleaseControlId::Provenance, $records->provenance->verification->reason ?? $unverified),
            new ReleaseControl(ReleaseControlId::SecurityScan, $judgment->reason),
            new ReleaseControl(ReleaseControlId::DependencyInventory, self::inventoried($review)),
            new ReleaseControl(ReleaseControlId::LicenseReview, self::licensing($review)),
        ];

        return new self(ReleaseVerdict::of($controls), $artifact, $expected, $controls, $records->provenance, $judgment->evidence, $review);
    }

    /** 0 admitted, 1 rejected, 2 incomplete. */
    public function exitCode(): int
    {
        return match ($this->result) {
            ReleaseVerdict::Admitted => 0,
            ReleaseVerdict::Rejected => 1,
            ReleaseVerdict::Incomplete => 2,
        };
    }

    public function summary(): string
    {
        $lines = [...$this->header(), '', ...$this->table()];
        if ($this->review instanceof DependencyReview) {
            array_push($lines, '', ...$this->review->scopeTable());
        }
        $lines[] = '';
        $lines[] = $this->result->sentence();
        $advice = $this->advice();
        if ([] !== $advice) {
            array_push($lines, '', 'What to do:', ...$advice);
        }
        $lines[] = '';
        $lines[] = 'An admission says the artifact is the attested build of the expected source and that its evidence is';
        $lines[] = 'complete under the owner policy. It is not proof of security, the license review is not a statement';
        $lines[] = 'of compliance, and no SLSA level is claimed.';

        return implode("\n", $lines) . "\n";
    }

    /** @return list<string> The artifact and the expected source, and what the attestation, the evidence and the inventory say */
    private function header(): array
    {
        return [
            'Release admission of ' . $this->artifact->name,
            $this->artifact->file instanceof ArtifactFile ? \sprintf('Artifact: SHA-256 %s, %d bytes.', $this->artifact->file->sha256->digits, $this->artifact->file->bytes) : 'Artifact: not readable.',
            \sprintf('Expected: %s at revision %s on %s, built by %s.', $this->expected->repository, $this->expected->revision->digits, $this->expected->ref, $this->expected->workflow),
            $this->attestation(),
            $this->evidence instanceof VerifiedEvidence ? \sprintf('Evidence: SHA-256 %s, %d finding(s), %d blocking.', $this->evidence->sha256->digits, $this->evidence->findings, $this->evidence->blocking) : 'Evidence: not verified.',
            $this->review instanceof DependencyReview ? \sprintf(
                'Inventory: %s %s, %d package(s), toolchain %s; SBOM SHA-256 %s.',
                $this->review->subject->name,
                $this->review->subject->version,
                \count($this->review->packages),
                $this->review->toolchain->label(),
                $this->review->sbomDigest->digits,
            ) : 'Inventory: not admitted.',
        ];
    }

    /** What the verified certificate says; `(not shown)` stands for a field it left out. */
    private function attestation(): string
    {
        $attested = $this->provenance->verification?->attested;

        return $attested instanceof AttestedBuild ? \sprintf(
            'Attested: revision %s on %s, signed by %s, run %s.',
            $attested->revision->digits ?? '(not shown)',
            $attested->ref ?? '(not shown)',
            $attested->signer ?? '(not shown)',
            $attested->run ?? '(not shown)',
        ) : 'Attested: no verified attestation.';
    }

    /** @return list<string> A header and one line for each control: its result and its reason */
    private function table(): array
    {
        $lines = [\sprintf('  %-22s %-12s %s', 'CONTROL', 'RESULT', 'REASON')];
        foreach ($this->controls as $control) {
            $lines[] = \sprintf('  %-22s %-12s %s', $control->id->value, $control->reason->status()->value, $control->reason->value);
        }

        return $lines;
    }

    /** @return list<string> What to do about each control that did not pass */
    private function advice(): array
    {
        $advice = [];
        foreach ($this->controls as $control) {
            $remediation = $control->reason->remediation();
            if (null !== $remediation) {
                // Two controls can fail for one reason, such as an unreadable artifact; the advice is given once.
                $advice[$remediation] ??= \sprintf('  %s: %s', $control->id->value, $remediation);
            }
        }

        return array_values($advice);
    }

    /** The inventory of the SBOM; null when there is none or it is not admitted. */
    private static function inventory(?string $sbom): ?DependencyInventory
    {
        try {
            return null === $sbom ? null : DependencyInventory::fromCycloneDx($sbom);
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    /** Whether the artifact is the file the checksum was written for. */
    private static function integrity(ReleaseArtifact $artifact, ?string $checksum): ReleaseReason
    {
        if (! $artifact->file instanceof ArtifactFile) {
            return ReleaseReason::ArtifactUnreadable;
        }
        // The digest a sha256sum file records for the artifact's file name: exactly one entry may carry it.
        $recorded = [];
        foreach (null === $checksum ? [] : explode("\n", $checksum) as $line) {
            $line = rtrim($line, "\r");
            if ('' === $line) {
                continue;
            }
            if (1 !== preg_match('/\A([0-9a-f]{64}) [ *]([^\x00-\x1F]{1,4096})\z/', $line, $entry)) {
                return ReleaseReason::ChecksumNotAdmitted;
            }
            if ($entry[2] === $artifact->name) {
                $recorded[] = Sha256::from($entry[1]);
            }
        }
        if (1 !== \count($recorded)) {
            return ReleaseReason::ChecksumNotAdmitted;
        }

        return $recorded[0]->equals($artifact->file->sha256) ? ReleaseReason::ChecksumMatch : ReleaseReason::ChecksumMismatch;
    }

    /** Whether the inventory describes everything the project needs, and the evidence is about the same locks. */
    private static function inventoried(?DependencyReview $review): ReleaseReason
    {
        return match (true) {
            ! $review instanceof DependencyReview => ReleaseReason::SbomNotAdmitted,
            [] !== $review->unresolved => ReleaseReason::UnresolvedRequirements,
            $review->unmatched > 0 => ReleaseReason::EvidenceMismatch,
            default => ReleaseReason::Complete,
        };
    }

    /** The licenses are reported, never judged: whether one is acceptable is not decided here. */
    private static function licensing(?DependencyReview $review): ReleaseReason
    {
        if (! $review instanceof DependencyReview) {
            return ReleaseReason::SbomNotAdmitted;
        }
        $identified = array_all($review->packages, static fn(ReviewedPackage $reviewed): bool => LicenseState::Identified === $reviewed->package->licenses->state());

        return $identified ? ReleaseReason::AllIdentified : ReleaseReason::NotAllIdentified;
    }
}
