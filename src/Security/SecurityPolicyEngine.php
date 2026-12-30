<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use KaririCode\Devkit\Core\DigestFormat;
use KaririCode\Devkit\Exception\InvalidSecurityPolicyEvaluationException;

/**
 * Evaluates normalized reports supplied by trusted adapters, not raw process output.
 *
 * @internal
 */
final readonly class SecurityPolicyEngine
{
    /** @param list<ProviderScanReport> $reports */
    public function evaluate(SecurityConfiguration $configuration, SecurityPolicy $policy, string $scope, array $reports): PolicyDecision
    {
        if (1 !== preg_match(DigestFormat::SHA256, $scope) || ! array_is_list($reports) || \count($reports) > SecurityConfiguration::MAX_PROVIDERS) {
            throw InvalidSecurityPolicyEvaluationException::malformedScopeOrReportList();
        }
        $seen = [];
        $reasons = [];
        foreach ($reports as $report) {
            if (isset($seen[$report->provider])) {
                $reasons[] = PolicyReason::duplicate($report->provider);
            }
            $seen[$report->provider] = true;
            array_push($reasons, ...$this->inspect($report, $configuration, $policy, $scope));
        }
        foreach ($configuration->required as $id) {
            if (! isset($seen[$id])) {
                $reasons[] = PolicyReason::missing($id);
            }
        }

        return new PolicyDecision($reasons);
    }

    /**
     * The reasons one report fails the policy: its pin, its scope, its status and its findings.
     * @return list<PolicyReason>
     */
    private function inspect(ProviderScanReport $report, SecurityConfiguration $configuration, SecurityPolicy $policy, string $scope): array
    {
        $id = $report->provider;
        $reasons = [];
        $provider = $configuration->providers[$id] ?? null;
        if (null === $provider) {
            $reasons[] = PolicyReason::unregistered($id);
        } elseif ($provider->version !== $report->version || ! hash_equals($provider->pin->sha256, $report->sha256)) {
            $reasons[] = PolicyReason::pinMismatch($id);
        }
        if (! hash_equals($scope, $report->scope)) {
            $reasons[] = PolicyReason::scopeMismatch($id);
        }
        if (ScanStatus::Complete !== $report->status) {
            $reasons[] = PolicyReason::incomplete($id, $report->status);
        }

        return [...$reasons, ...$this->inspectFindings($report, $policy)];
    }

    /**
     * The reasons the findings of one report give: a finding of another provider or pin, and a finding the policy blocks.
     * @return list<PolicyReason>
     */
    private function inspectFindings(ProviderScanReport $report, SecurityPolicy $policy): array
    {
        $id = $report->provider;
        $reasons = [];
        foreach ($report->findings as $finding) {
            if ($id !== $finding->provider || $report->version !== $finding->providerVersion || $report->sha256 !== $finding->providerSha256) {
                $reasons[] = PolicyReason::findingOriginMismatch($id);
            }
            if ($policy->blocks($finding->classification->severity)) {
                $reasons[] = PolicyReason::blockingFinding($id, $finding);
            }
        }

        return $reasons;
    }
}
