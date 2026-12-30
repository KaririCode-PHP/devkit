<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use InvalidArgumentException;
use KaririCode\Devkit\ValueObject\Sha256;

/**
 * The scan evidence handed to a release admission, with the owner documents it has to verify under. It judges
 * whether that evidence admits a release of the expected build.
 *
 * @internal
 */
final readonly class ScanEvidence
{
    /** The official components of the framework come from this owner on GitHub. */
    private const string OFFICIAL_OWNER = 'kariricode-php/';

    /**
     * @param string|null $bytes Null when the evidence could not be read
     * @param Sha256 $sha256 Digest carried apart from the file
     * @param SecurityConfiguration|null $configuration Null when the owner document was not admitted
     * @param SecurityPolicy|null $policy Null when the owner document was not admitted
     */
    public function __construct(
        public ?string $bytes,
        public Sha256 $sha256,
        public ?SecurityConfiguration $configuration,
        public ?SecurityPolicy $policy,
    ) {}

    /**
     * Whether this is the evidence of the expected revision: verified under the owner documents, passed by the
     * policy, and with a completed dependency audit for each lock the inventory covers.
     */
    public function judge(ExpectedBuild $expected, ?DependencyInventory $inventory): EvidenceJudgment
    {
        if (null === $this->bytes) {
            return new EvidenceJudgment(ReleaseReason::EvidenceMissing);
        }
        if (! $this->configuration instanceof SecurityConfiguration || ! $this->policy instanceof SecurityPolicy) {
            return new EvidenceJudgment(ReleaseReason::OwnerDocumentsNotAdmitted);
        }
        if (! $this->sha256->matches($this->bytes)) {
            return new EvidenceJudgment(ReleaseReason::EvidenceDigestMismatch);
        }

        try {
            $declared = SecurityEvidence::declaredContext($this->bytes);
            if (! $declared->source->revision->equals($expected->revision)) {
                return new EvidenceJudgment(ReleaseReason::EvidenceRevisionMismatch);
            }
            if ($declared->source->dirty) {
                return new EvidenceJudgment(ReleaseReason::EvidenceUncommittedChanges);
            }
            $context = new EvidenceContext($this->configuration, $this->policy, $declared->source, $declared->runId);
            $decision = SecurityEvidence::verify($this->bytes, $this->sha256, $context);
            $reports = SecurityEvidence::reports($this->bytes);
        } catch (InvalidArgumentException) {
            return new EvidenceJudgment(ReleaseReason::EvidenceNotVerified);
        }
        $reason = self::decided($decision, $reports, $inventory);
        if (self::belowFloor($reason, $expected, $context, $inventory)) {
            $reason = ReleaseReason::SecurityFloorIncomplete;
        }

        return new EvidenceJudgment($reason, new VerifiedEvidence(
            $this->sha256,
            array_sum(array_map(static fn(ProviderScanReport $report): int => \count($report->findings), $reports)),
            $decision->blockingFindingCount(),
        ));
    }

    /**
     * Whether verified evidence admits the release: the scan is complete under the policy, the dependency audit
     * of each lock the inventory covers completed, and no finding blocks.
     * @param list<ProviderScanReport> $reports
     */
    private static function decided(PolicyDecision $decision, array $reports, ?DependencyInventory $inventory): ReleaseReason
    {
        $audited = [];
        foreach ($reports as $report) {
            if (ScanStatus::Complete === $report->status) {
                $audited[] = $report->provider;
            }
        }
        $required = ! $inventory instanceof DependencyInventory || ToolchainInventory::NotInventoried === $inventory->toolchain
            ? [ComposerAuditAdapter::PROJECT]
            : [ComposerAuditAdapter::PROJECT, ComposerAuditAdapter::TOOLCHAIN];
        $outcome = $decision->outcome();

        return match (true) {
            PolicyOutcome::Incomplete === $outcome => ReleaseReason::ScanIncomplete,
            [] !== array_diff($required, $audited) => ReleaseReason::AuditNotPerformed,
            PolicyOutcome::Failed === $outcome => ReleaseReason::BlockingFindings,
            default => ReleaseReason::NoBlockingFindings,
        };
    }

    /**
     * Whether the scan of an official component was held to less than every one of them has to meet. An earlier
     * incomplete reason stays: it says more about what to do.
     */
    private static function belowFloor(ReleaseReason $reason, ExpectedBuild $expected, EvidenceContext $context, ?DependencyInventory $inventory): bool
    {
        return ControlStatus::Incomplete !== $reason->status()
            && str_starts_with(strtolower($expected->repository), self::OFFICIAL_OWNER)
            && ! self::hasKaririCodeFloor($context->configuration, $context->policy, $inventory);
    }

    /** The official component security floor (Specification section 24.2–24.3). Diagnostic scans remain configurable. */
    private static function hasKaririCodeFloor(SecurityConfiguration $configuration, SecurityPolicy $policy, ?DependencyInventory $inventory): bool
    {
        $required = $configuration->required;
        $mandatory = [ComposerAuditAdapter::PROJECT, ComposerAuditAdapter::TOOLCHAIN, PsalmTaintAdapter::ID, GitleaksAdapter::ID];

        return $policy->blocks(Severity::Medium)
            && ToolchainInventory::Inventoried === $inventory?->toolchain
            && [] === array_diff($mandatory, $required)
            && [] !== array_intersect([SemgrepAdapter::ID, SemgrepAdapter::OPENGREP], $required)
            && [] !== array_intersect([SemgrepAdapter::CONFIGURATION, SemgrepAdapter::OPENGREP_CONFIGURATION], $required);
    }
}
