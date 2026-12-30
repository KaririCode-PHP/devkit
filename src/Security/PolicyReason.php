<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/**
 * One reason the reports of a scan fail the owner policy, and the provider it concerns.
 *
 * @internal
 */
final readonly class PolicyReason
{
    /**
     * @param ScanStatus|null $status How the scan of the provider ended; only an incomplete one has it
     * @param string|null $findingSha256 SHA-256 of the canonical record of the finding; only a blocking one has it
     */
    private function __construct(
        public PolicyReasonKind $kind,
        public string $provider,
        public ?ScanStatus $status = null,
        public ?string $findingSha256 = null,
    ) {}

    /** The provider reported more than once. */
    public static function duplicate(string $provider): self
    {
        return new self(PolicyReasonKind::Duplicate, $provider);
    }

    /** The owner requires the provider, and it did not report. */
    public static function missing(string $provider): self
    {
        return new self(PolicyReasonKind::Missing, $provider);
    }

    /** The owner configuration does not hold the provider. */
    public static function unregistered(string $provider): self
    {
        return new self(PolicyReasonKind::Unregistered, $provider);
    }

    /** The report comes from another version or executable than the owner pinned. */
    public static function pinMismatch(string $provider): self
    {
        return new self(PolicyReasonKind::PinMismatch, $provider);
    }

    /** The report was made for another scan. */
    public static function scopeMismatch(string $provider): self
    {
        return new self(PolicyReasonKind::ScopeMismatch, $provider);
    }

    /** The scan of the provider did not complete. */
    public static function incomplete(string $provider, ScanStatus $status): self
    {
        return new self(PolicyReasonKind::Incomplete, $provider, status: $status);
    }

    /** The report holds a finding of another provider, version or executable. */
    public static function findingOriginMismatch(string $provider): self
    {
        return new self(PolicyReasonKind::FindingOriginMismatch, $provider);
    }

    /** The policy blocks a finding the provider reported. */
    public static function blockingFinding(string $provider, SecurityFinding $finding): self
    {
        return new self(PolicyReasonKind::BlockingFinding, $provider, findingSha256: hash('sha256', SecurityFindingRecord::canonicalJson($finding)));
    }

    /** The reason as evidence records it: its kind, its provider and what the kind adds to them. */
    public function text(): string
    {
        $detail = $this->status instanceof ScanStatus ? $this->status->value : $this->findingSha256;

        return $this->kind->value . ':' . $this->provider . (null === $detail ? '' : ':' . $detail);
    }
}
