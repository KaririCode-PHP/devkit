<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use InvalidArgumentException;
use JsonException;

/** Canonical evidence for one caller-authenticated scan scope. Not a signature. */
final readonly class SecurityEvidence
{
    private const int MAX_BYTES = 8_388_608;
    private const int MAX_FINDINGS = 10_000;

    public static function scope(SecurityConfiguration $configuration, SecurityPolicy $policy, string $revision, string $sourceDigest, bool $dirty, string $runId): string
    {
        return hash('sha256', self::encode(self::context($configuration, $policy, $revision, $sourceDigest, $dirty, $runId)));
    }

    /** @return array<string, string|bool> */
    private static function context(SecurityConfiguration $configuration, SecurityPolicy $policy, string $revision, string $sourceDigest, bool $dirty, string $runId): array
    {
        if (1 !== preg_match('/\A(?:[0-9a-f]{40}|[0-9a-f]{64})\z/', $revision)
            || 1 !== preg_match('/\A[0-9a-f]{64}\z/', $sourceDigest)
            || 1 !== preg_match('/\A[0-9a-f]{32}\z/', $runId)) {
            throw new InvalidArgumentException('Invalid evidence context.');
        }

        return [
            'schema_version' => '1.0',
            'revision' => $revision,
            'source_sha256' => $sourceDigest,
            'dirty' => $dirty,
            'run_id' => $runId,
            'configuration_sha256' => hash('sha256', self::encode(['schema_version' => '1.0', 'required' => $configuration->required, 'providers' => $configuration->providers])),
            'policy_sha256' => hash('sha256', self::encode(['schema_version' => '1.0', 'minimum_blocking_severity' => $policy->minimumBlockingSeverity])),
        ];
    }

    /** @param list<ProviderScanReport> $reports */
    public static function create(SecurityConfiguration $configuration, SecurityPolicy $policy, string $revision, string $sourceDigest, bool $dirty, string $runId, array $reports): string
    {
        $context = self::context($configuration, $policy, $revision, $sourceDigest, $dirty, $runId);
        $scope = hash('sha256', self::encode($context));
        if (! array_is_list($reports) || \count($reports) > 64) {
            throw new InvalidArgumentException('Invalid evidence reports.');
        }
        $total = 0;
        $records = [];
        foreach ($reports as $report) {
            if (! $report instanceof ProviderScanReport) {
                throw new InvalidArgumentException('Invalid evidence report.');
            }
            $total += \count($report->findings);
            if ($total > self::MAX_FINDINGS) {
                throw new InvalidArgumentException('Evidence finding budget exceeded.');
            }
            $findings = array_map(static fn (SecurityFinding $finding): string => $finding->canonicalJson(), $report->findings);
            sort($findings, SORT_STRING);
            $records[] = self::encode([
                'provider' => $report->provider, 'version' => $report->version, 'sha256' => $report->sha256,
                'scope' => $report->scope, 'status' => $report->status->value,
                'findings' => array_map(static fn (string $finding): mixed => json_decode($finding, true, 16, JSON_THROW_ON_ERROR), $findings),
            ]);
        }
        sort($records, SORT_STRING);
        $decision = new SecurityPolicyEngine()->evaluate($configuration, $policy, $scope, $reports);
        $bytes = self::encode([
            'context' => $context, 'scope' => $scope,
            'reports' => array_map(static fn (string $record): mixed => json_decode($record, true, 16, JSON_THROW_ON_ERROR), $records),
            'decision' => $decision,
        ]);
        if (\strlen($bytes) > self::MAX_BYTES) {
            throw new InvalidArgumentException('Evidence byte budget exceeded.');
        }

        return $bytes;
    }

    /**
     * The expected digest and context must arrive through a trusted independent channel.
     * Valid evidence can contain a failed decision; verification is not approval.
     * @return array{passed: bool, reasons: list<string>}
     */
    public static function verify(string $bytes, string $expectedDigest, SecurityConfiguration $configuration, SecurityPolicy $policy, string $revision, string $sourceDigest, bool $dirty, string $runId): array
    {
        if (\strlen($bytes) > self::MAX_BYTES || 1 !== preg_match('/\A[0-9a-f]{64}\z/', $expectedDigest)
            || ! hash_equals($expectedDigest, hash('sha256', $bytes))) {
            throw new InvalidArgumentException('Evidence integrity check failed.');
        }

        $reports = self::reports($bytes);
        $canonical = self::create($configuration, $policy, $revision, $sourceDigest, $dirty, $runId, $reports);
        // Exact canonical bytes reject duplicate keys, extra fields, forged decisions and context changes.
        if (! hash_equals($canonical, $bytes)) {
            throw new InvalidArgumentException('Evidence does not match recomputed canonical content.');
        }

        return new SecurityPolicyEngine()->evaluate($configuration, $policy, self::scope($configuration, $policy, $revision, $sourceDigest, $dirty, $runId), $reports);
    }

    /**
     * The provider reports an evidence document records. Reading is not verification: evidence
     * that did not come from this process goes through verify() first.
     * @return list<ProviderScanReport>
     */
    public static function reports(string $bytes): array
    {
        if (\strlen($bytes) > self::MAX_BYTES) {
            throw new InvalidArgumentException('Evidence byte budget exceeded.');
        }

        try {
            $document = json_decode($bytes, true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new InvalidArgumentException('Invalid evidence JSON.');
        }
        if (! \is_array($document) || ! \is_array($document['reports'] ?? null)
            || ! array_is_list($document['reports']) || \count($document['reports']) > 64) {
            throw new InvalidArgumentException('Invalid evidence reports.');
        }
        $reports = [];
        $total = 0;
        foreach ($document['reports'] as $record) {
            if (! \is_array($record) || ! \is_array($record['findings'] ?? null) || ! array_is_list($record['findings'])) {
                throw new InvalidArgumentException('Invalid evidence report.');
            }
            $total += \count($record['findings']);
            if ($total > self::MAX_FINDINGS) {
                throw new InvalidArgumentException('Evidence finding budget exceeded.');
            }
            $reports[] = self::restoreReport($record);
        }

        return $reports;
    }

    /**
     * The revision and state an evidence document says it was produced for. Like reports(), this is
     * reading, not verification.
     * @return array{revision: string, source_sha256: string, dirty: bool, run_id: string}
     */
    public static function declaredContext(string $bytes): array
    {
        try {
            $document = \strlen($bytes) > self::MAX_BYTES ? null : json_decode($bytes, true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            $document = null;
        }
        $context = \is_array($document) ? $document['context'] ?? null : null;
        $revision = \is_array($context) ? $context['revision'] ?? null : null;
        $source = \is_array($context) ? $context['source_sha256'] ?? null : null;
        $dirty = \is_array($context) ? $context['dirty'] ?? null : null;
        $run = \is_array($context) ? $context['run_id'] ?? null : null;
        if (! \is_string($revision) || 1 !== preg_match('/\A(?:[0-9a-f]{40}|[0-9a-f]{64})\z/', $revision)
            || ! \is_string($source) || 1 !== preg_match('/\A[0-9a-f]{64}\z/', $source)
            || ! \is_bool($dirty) || ! \is_string($run) || 1 !== preg_match('/\A[0-9a-f]{32}\z/', $run)) {
            throw new InvalidArgumentException('Invalid evidence context.');
        }

        return ['revision' => $revision, 'source_sha256' => $source, 'dirty' => $dirty, 'run_id' => $run];
    }

    /** @param array<array-key, mixed> $record */
    private static function restoreReport(array $record): ProviderScanReport
    {
        foreach (['provider', 'version', 'sha256', 'scope', 'status'] as $key) {
            if (! \is_string($record[$key] ?? null)) {
                throw new InvalidArgumentException('Invalid evidence report identity.');
            }
        }
        $status = ScanStatus::tryFrom($record['status']);
        if (null === $status || ! \is_array($record['findings'] ?? null) || ! array_is_list($record['findings'])) {
            throw new InvalidArgumentException('Invalid evidence report status or findings.');
        }
        $findings = [];
        foreach ($record['findings'] as $finding) {
            if (! \is_array($finding)) {
                throw new InvalidArgumentException('Invalid evidence finding.');
            }
            $fields = [];
            foreach ($finding as $key => $value) {
                if (! \is_string($key)) {
                    throw new InvalidArgumentException('Invalid evidence finding key.');
                }
                $fields[$key] = $value;
            }
            $findings[] = SecurityFinding::fromArray($fields);
        }

        return new ProviderScanReport($record['provider'], $record['version'], $record['sha256'], $record['scope'], $status, $findings);
    }

    private static function encode(mixed $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }
}
