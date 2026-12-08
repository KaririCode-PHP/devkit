<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use InvalidArgumentException;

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
            throw new InvalidArgumentException('Invalid policy evaluation input.');
        }
        $seen = [];
        $reasons = [];
        foreach ($reports as $report) {
            $this->inspect($report, $configuration, $policy, $scope, $seen, $reasons);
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
     * @param array<string, bool> $seen
     * @param list<string> $reasons
     */
    private function inspect(ProviderScanReport $report, SecurityConfiguration $configuration, SecurityPolicy $policy, string $scope, array &$seen, array &$reasons): void
    {
        $id = $report->provider;
        if (isset($seen[$id])) {
            $reasons[] = 'duplicate:' . $id;
        }
        $seen[$id] = true;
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
        foreach ($report->findings as $finding) {
            $record = $finding->toArray();
            if ($id !== $record['provider'] || $report->version !== $record['provider_version'] || $report->sha256 !== $record['provider_sha256']) {
                $reasons[] = 'finding_origin_mismatch:' . $id;
            }
            if ($policy->blocks((string) $record['severity'])) {
                $reasons[] = 'blocking_finding:' . $id . ':' . hash('sha256', $finding->canonicalJson());
            }
        }
    }
}
