<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use KaririCode\Devkit\Exception\InvalidSecurityPolicyEvaluationException;

/** Evaluates normalized reports supplied by trusted adapters, not raw process output. */
final readonly class SecurityPolicyEngine
{
    /**
     * @param list<ProviderScanReport> $reports
     * @return array{passed: bool, reasons: list<string>}
     */
    public function evaluate(SecurityConfiguration $configuration, SecurityPolicy $policy, string $scope, array $reports): array
    {
        if (1 !== preg_match('/\A[0-9a-f]{64}\z/', $scope) || ! array_is_list($reports) || \count($reports) > 64) {
            throw InvalidSecurityPolicyEvaluationException::malformedScopeOrReportList();
        }
        $seen = [];
        $reasons = [];
        foreach ($reports as $report) {
            if (isset($seen[$report->provider])) {
                $reasons[] = 'duplicate:' . $report->provider;
            }
            $seen[$report->provider] = true;
            array_push($reasons, ...$this->inspect($report, $configuration, $policy, $scope));
        }
        foreach ($configuration->required as $id) {
            if (! isset($seen[$id])) {
                $reasons[] = 'missing:' . $id;
            }
        }
        $reasons = array_values(array_unique($reasons));
        sort($reasons, SORT_STRING);

        return ['passed' => [] === $reasons, 'reasons' => $reasons];
    }

    /**
     * The reasons one report fails the policy: its pin, its scope, its status and its findings.
     * @return list<string>
     */
    private function inspect(ProviderScanReport $report, SecurityConfiguration $configuration, SecurityPolicy $policy, string $scope): array
    {
        $id = $report->provider;
        $reasons = [];
        $pin = $configuration->providers[$id] ?? null;
        if (null === $pin) {
            $reasons[] = 'unregistered:' . $id;
        } elseif ($pin['version'] !== $report->version || ! hash_equals($pin['sha256'], $report->sha256)) {
            $reasons[] = 'pin_mismatch:' . $id;
        }
        if (! hash_equals($scope, $report->scope)) {
            $reasons[] = 'scope_mismatch:' . $id;
        }
        if (ScanStatus::Complete !== $report->status) {
            $reasons[] = 'incomplete:' . $id . ':' . $report->status->value;
        }

        return [...$reasons, ...$this->inspectFindings($report, $policy)];
    }

    /**
     * The reasons the findings of one report give: a finding of another provider or pin, and a finding the policy blocks.
     * @return list<string>
     */
    private function inspectFindings(ProviderScanReport $report, SecurityPolicy $policy): array
    {
        $id = $report->provider;
        $reasons = [];
        foreach ($report->findings as $finding) {
            $record = $finding->toArray();
            if ($id !== $record['provider'] || $report->version !== $record['provider_version'] || $report->sha256 !== $record['provider_sha256']) {
                $reasons[] = 'finding_origin_mismatch:' . $id;
            }
            if ($policy->blocks((string) $record['severity'])) {
                $reasons[] = 'blocking_finding:' . $id . ':' . hash('sha256', $finding->canonicalJson());
            }
        }

        return $reasons;
    }
}
