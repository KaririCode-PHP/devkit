<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use JsonException;
use KaririCode\Devkit\Core\Decoded;
use KaririCode\Devkit\Exception\InvalidEvidenceContextException;
use KaririCode\Devkit\Exception\InvalidEvidenceReportException;

/**
 * Owner-host decision over independently authenticated, semantically reviewed
 * control records and actual report bytes. It never enrolls the owner, interprets
 * candidate self-assertions or publishes an artifact.
 */
final readonly class PortalAdmissionGate
{
    public function __construct(private PortalScopeVerifier $scopeVerifier = new PortalScopeVerifier()) {}

    /** @param array<string, string> $tools */
    public function prepare(PortalScope $scope, PortalEvidenceContext $context, array $tools, PortalPromotionEvidence $evidence): PortalAdmissionDecision
    {
        $set = $this->verifyControls($scope, $context, $evidence);
        $this->scopeVerifier->verifyTools($scope, $tools);
        $context->source->verifyAfterBuild($scope, $tools['git']);
        $context->output->verify($scope->output);

        return new PortalAdmissionDecision(
            $this->result($set),
            $context->digest,
            hash('sha256', $set->digest . $evidence->applicability->digest),
            $context->output->artifactDigest,
        );
    }

    private function verifyControls(PortalScope $scope, PortalEvidenceContext $context, PortalPromotionEvidence $evidence): PortalControlSet
    {
        if (! hash_equals($context->digest, $evidence->applicability->contextDigest)) {
            throw InvalidEvidenceContextException::malformed();
        }
        $records = [];
        foreach ($evidence->controls as $control) {
            $record = $control->verify($context);
            if (PortalControlOutcome::Pass === $record->outcome) {
                $this->verifyReport($scope, $context, $record, $control->report);
            }
            $records[] = $record;
        }
        $set = PortalControlSet::verify($context, $records);
        if (! hash_equals($evidence->expectedSetDigest, $set->digest)) {
            throw InvalidEvidenceContextException::malformed();
        }

        return $set;
    }

    private function verifyReport(PortalScope $scope, PortalEvidenceContext $context, PortalControlRecord $record, string $report): void
    {
        try {
            $canonical = json_encode(json_decode($report, false, 32, JSON_THROW_ON_ERROR), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
            if (! hash_equals($report, $canonical)) {
                throw InvalidEvidenceReportException::recordIsMalformed();
            }
            $data = Decoded::map(json_decode($report, true, 32, JSON_THROW_ON_ERROR));
        } catch (JsonException) {
            throw InvalidEvidenceReportException::recordIsMalformed();
        }
        if (null === $data || '1.0' !== ($data['schema_version'] ?? null)
            || $record->control !== ($data['control'] ?? null)
            || $context->digest !== ($data['context_digest'] ?? null)) {
            throw InvalidEvidenceReportException::recordIsMalformed();
        }
        $this->verifyReportSubject($scope, $context, $record, $data);
    }

    /** @param array<string, mixed> $data */
    private function verifyReportSubject(PortalScope $scope, PortalEvidenceContext $context, PortalControlRecord $record, array $data): void
    {
        if ('scope' === $record->control) {
            $this->verifyScopeReport($scope, $context, $data);

            return;
        }
        if ('dependencies' !== $record->control && $context->output->artifactDigest !== ($data['artifact_digest'] ?? null)) {
            throw InvalidEvidenceReportException::identityIsMalformed();
        }
        if (0 !== ($data['exit_code'] ?? null)) {
            throw InvalidEvidenceReportException::statusOrFindingsAreMalformed();
        }
        if ('publication' === $record->control && 'pre-promotion' !== ($data['phase'] ?? null)) {
            throw InvalidEvidenceReportException::identityIsMalformed();
        }
        $this->verifyExecutionReport($record, $data);
    }

    /** @param array<string, mixed> $data */
    private function verifyScopeReport(PortalScope $scope, PortalEvidenceContext $context, array $data): void
    {
        if ($context->source->digest !== ($data['source_digest'] ?? null)
            || $context->output->artifactDigest !== ($data['artifact_digest'] ?? null)
            || $context->source->ownerDigest !== ($data['owner_digest'] ?? null)
            || $scope->policy->toolchain !== ($data['toolchain'] ?? null)) {
            throw InvalidEvidenceReportException::identityIsMalformed();
        }
    }

    /** @param array<string, mixed> $data */
    private function verifyExecutionReport(PortalControlRecord $record, array $data): void
    {
        $plan = Decoded::string($data['plan_digest'] ?? null);
        $stdout = Decoded::string($data['stdout_base64'] ?? null);
        $stderr = Decoded::string($data['stderr_base64'] ?? null);
        if (null === $plan || 1 !== preg_match('/\A[0-9a-f]{64}\z/', $plan)
            || ! $this->canonicalBase64($stdout) || ! $this->canonicalBase64($stderr)
            || ('build' !== $record->control && '' === $stdout)) {
            throw InvalidEvidenceReportException::recordIsMalformed();
        }
    }

    private function canonicalBase64(?string $value): bool
    {
        if (null === $value) {
            return false;
        }
        $decoded = base64_decode($value, true);

        return false !== $decoded && hash_equals(base64_encode($decoded), $value);
    }

    /** @param array<string, string> $tools */
    public function complete(PortalScope $scope, PortalEvidenceContext $context, array $tools, PortalPostPromotionEvidence $evidence): PortalAdmissionDecision
    {
        $actual = $this->publicationReport($scope, $context, $tools, new PortalAcquiredPublication($evidence->prePromotion, $evidence->expectedDecisionDigest, $evidence->acquisition));
        $record = $evidence->publication->verify($context);
        if ('publication' !== $record->control || ! hash_equals($actual, $evidence->publication->report)) {
            throw InvalidEvidenceReportException::identityIsMalformed();
        }
        $result = match ($record->outcome) {
            PortalControlOutcome::Pass => PortalAdmissionResult::PublicationVerified,
            PortalControlOutcome::Fail => PortalAdmissionResult::Rejected,
            default => PortalAdmissionResult::Incomplete,
        };

        return new PortalAdmissionDecision($result, $context->digest, hash('sha256', $evidence->expectedDecisionDigest . $record->digest), $context->output->artifactDigest);
    }

    /**
     * Recompute readiness and published bytes before an independent reviewer
     * authenticates the post-promotion record. This returns no admission decision.
     *
     * @param array<string, string> $tools
     */
    public function publicationReport(PortalScope $scope, PortalEvidenceContext $context, array $tools, PortalAcquiredPublication $evidence): string
    {
        $prior = $this->prepare($scope, $context, $tools, $evidence->prePromotion);
        if (PortalAdmissionResult::ReadyForPromotion !== $prior->result || ! hash_equals($evidence->expectedDecisionDigest, $prior->digest)) {
            throw InvalidEvidenceContextException::malformed();
        }
        $set = $this->verifyControls($scope, $context, $evidence->prePromotion);

        return new PortalPublicationVerifier($set, $evidence->prePromotion->expectedSetDigest)->verify($scope, $context, $tools, $evidence->acquisition);
    }

    private function result(PortalControlSet $set): PortalAdmissionResult
    {
        $outcomes = $set->nonPassingControls();
        if ([] === $outcomes) {
            return PortalAdmissionResult::ReadyForPromotion;
        }

        return \in_array(PortalControlOutcome::Fail, $outcomes, true)
            ? PortalAdmissionResult::Rejected : PortalAdmissionResult::Incomplete;
    }
}
