<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use InvalidArgumentException;
use JsonException;
use KaririCode\Devkit\Core\Decoded;

/** Canonical evidence for one caller-authenticated scan scope. Not a signature. */
final readonly class SecurityEvidence
{
    private const int MAX_BYTES = 8_388_608;
    private const int MAX_FINDINGS = 10_000;

    public static function scope(EvidenceContext $context): string
    {
        return hash('sha256', self::encode(self::context($context)));
    }

    /** @return array<string, string|bool> */
    private static function context(EvidenceContext $context): array
    {
        $source = $context->source;
        if (1 !== preg_match('/\A(?:[0-9a-f]{40}|[0-9a-f]{64})\z/', $source->revision)
            || 1 !== preg_match('/\A[0-9a-f]{64}\z/', $source->sha256)
            || 1 !== preg_match('/\A[0-9a-f]{32}\z/', $context->runId)) {
            throw new InvalidArgumentException('Invalid evidence context.');
        }
        $configuration = $context->configuration;

        return [
            'schema_version' => '1.0',
            'revision' => $source->revision,
            'source_sha256' => $source->sha256,
            'dirty' => $source->dirty,
            'run_id' => $context->runId,
            'configuration_sha256' => hash('sha256', self::encode(['schema_version' => '1.0', 'required' => $configuration->required, 'providers' => $configuration->providers])),
            'policy_sha256' => hash('sha256', self::encode(['schema_version' => '1.0', 'minimum_blocking_severity' => $context->policy->minimumBlockingSeverity])),
        ];
    }

    /** @param list<ProviderScanReport> $reports */
    public static function create(EvidenceContext $context, array $reports): string
    {
        $fields = self::context($context);
        $scope = hash('sha256', self::encode($fields));
        if (\count($reports) > 64) {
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
        $decision = new SecurityPolicyEngine()->evaluate($context->configuration, $context->policy, $scope, $reports);
        $bytes = self::encode([
            'context' => $fields, 'scope' => $scope,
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
    public static function verify(string $bytes, string $expectedDigest, EvidenceContext $context): array
    {
        if (\strlen($bytes) > self::MAX_BYTES || 1 !== preg_match('/\A[0-9a-f]{64}\z/', $expectedDigest)
            || ! hash_equals($expectedDigest, hash('sha256', $bytes))) {
            throw new InvalidArgumentException('Evidence integrity check failed.');
        }

        $reports = self::reports($bytes);
        $canonical = self::create($context, $reports);
        // Exact canonical bytes reject duplicate keys, extra fields, forged decisions and context changes.
        if (! hash_equals($canonical, $bytes)) {
            throw new InvalidArgumentException('Evidence does not match recomputed canonical content.');
        }

        return new SecurityPolicyEngine()->evaluate($context->configuration, $context->policy, self::scope($context), $reports);
    }

    /**
     * The provider reports an evidence document records. Reading is not verification: evidence
     * that did not come from this process goes through verify() first.
     * @return list<ProviderScanReport>
     */
    public static function reports(string $bytes): array
    {
        $reports = [];
        $total = 0;
        $records = self::records($bytes);
        foreach (array_keys($records) as $position) {
            $record = Decoded::array($records[$position]);
            $findings = Decoded::array($record['findings'] ?? null);
            if (null === $record || null === $findings || ! array_is_list($findings)) {
                throw new InvalidArgumentException('Invalid evidence report.');
            }
            $total += \count($findings);
            if ($total > self::MAX_FINDINGS) {
                throw new InvalidArgumentException('Evidence finding budget exceeded.');
            }
            $reports[] = self::restoreReport($record);
        }

        return $reports;
    }

    /**
     * The report records of an evidence document, once its size, its syntax and its list of reports are checked.
     * @return list<mixed>
     */
    private static function records(string $bytes): array
    {
        if (\strlen($bytes) > self::MAX_BYTES) {
            throw new InvalidArgumentException('Evidence byte budget exceeded.');
        }

        try {
            $document = Decoded::array(json_decode($bytes, true, 16, JSON_THROW_ON_ERROR));
        } catch (JsonException) {
            throw new InvalidArgumentException('Invalid evidence JSON.');
        }
        $reports = Decoded::array($document['reports'] ?? null);
        if (null === $reports || ! array_is_list($reports) || \count($reports) > 64) {
            throw new InvalidArgumentException('Invalid evidence reports.');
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
        $context = Decoded::array(self::member(self::document($bytes), 'context')) ?? [];
        $revision = Decoded::string($context['revision'] ?? null);
        $source = Decoded::string($context['source_sha256'] ?? null);
        $dirty = Decoded::bool($context['dirty'] ?? null);
        $run = Decoded::string($context['run_id'] ?? null);
        if (null === $revision || 1 !== preg_match('/\A(?:[0-9a-f]{40}|[0-9a-f]{64})\z/', $revision)
            || null === $source || 1 !== preg_match('/\A[0-9a-f]{64}\z/', $source)
            || null === $dirty || null === $run || 1 !== preg_match('/\A[0-9a-f]{32}\z/', $run)) {
            throw new InvalidArgumentException('Invalid evidence context.');
        }

        return ['revision' => $revision, 'source_sha256' => $source, 'dirty' => $dirty, 'run_id' => $run];
    }

    /** The decoded evidence document, or null when it is over the byte budget or is not JSON. */
    private static function document(string $bytes): mixed
    {
        try {
            return \strlen($bytes) > self::MAX_BYTES ? null : json_decode($bytes, true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }
    }

    /** A member of a decoded JSON object, or null when the value is not an object or the member is absent. */
    private static function member(mixed $value, string $key): mixed
    {
        return \is_array($value) ? $value[$key] ?? null : null;
    }

    /** @param array<array-key, mixed> $record */
    private static function restoreReport(array $record): ProviderScanReport
    {
        $provider = Decoded::string($record['provider'] ?? null);
        $version = Decoded::string($record['version'] ?? null);
        $sha256 = Decoded::string($record['sha256'] ?? null);
        $scope = Decoded::string($record['scope'] ?? null);
        $declared = Decoded::string($record['status'] ?? null);
        if (null === $provider || null === $version || null === $sha256 || null === $scope || null === $declared) {
            throw new InvalidArgumentException('Invalid evidence report identity.');
        }
        $status = ScanStatus::tryFrom($declared);
        $findings = Decoded::array($record['findings'] ?? null);
        if (null === $status || null === $findings || ! array_is_list($findings)) {
            throw new InvalidArgumentException('Invalid evidence report status or findings.');
        }

        return new ProviderScanReport(new ReportOrigin($provider, $version, $sha256, $scope), $status, array_map(self::restoreFinding(...), $findings));
    }

    private static function restoreFinding(mixed $finding): SecurityFinding
    {
        if (! \is_array($finding)) {
            throw new InvalidArgumentException('Invalid evidence finding.');
        }

        return SecurityFinding::fromArray(Decoded::map($finding) ?? throw new InvalidArgumentException('Invalid evidence finding key.'));
    }

    private static function encode(mixed $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }
}
