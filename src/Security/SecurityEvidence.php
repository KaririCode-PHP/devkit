<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use JsonException;
use KaririCode\Devkit\Core\Decoded;
use KaririCode\Devkit\Exception\EvidenceBudgetExceededException;
use KaririCode\Devkit\Exception\EvidenceIntegrityException;
use KaririCode\Devkit\Exception\InvalidDeclaredEvidenceContextException;
use KaririCode\Devkit\Exception\InvalidEvidenceContextException;
use KaririCode\Devkit\Exception\InvalidEvidenceFindingException;
use KaririCode\Devkit\Exception\InvalidEvidenceInputException;
use KaririCode\Devkit\Exception\InvalidEvidenceJsonException;
use KaririCode\Devkit\Exception\InvalidEvidenceReportException;
use KaririCode\Devkit\Exception\InvalidEvidenceReportListException;
use KaririCode\Devkit\Exception\NoncanonicalEvidenceException;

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
            throw InvalidEvidenceContextException::malformed();
        }

        return [
            'schema_version' => '1.0',
            'revision' => $source->revision,
            'source_sha256' => $source->sha256,
            'dirty' => $source->dirty,
            'run_id' => $context->runId,
            'configuration_sha256' => self::configurationDigest($context->configuration),
            'policy_sha256' => hash('sha256', self::encode(['schema_version' => '1.0', 'minimum_blocking_severity' => $context->policy->minimumBlockingSeverity])),
        ];
    }

    private static function configurationDigest(SecurityConfiguration $configuration): string
    {
        $transport = $configuration->composerTransport;
        $record = ['schema_version' => $transport instanceof ComposerTransport ? '1.1' : '1.0', 'required' => $configuration->required, 'providers' => $configuration->providers];
        if ($transport instanceof ComposerTransport) {
            $record['composer_transport'] = $transport->canonicalRecord();
        }

        return hash('sha256', self::encode($record));
    }

    /** @param list<ProviderScanReport> $reports */
    public static function create(EvidenceContext $context, array $reports): string
    {
        $fields = self::context($context);
        $scope = hash('sha256', self::encode($fields));
        if (\count($reports) > 64) {
            throw InvalidEvidenceInputException::tooManyReports();
        }
        $total = 0;
        $records = [];
        foreach ($reports as $report) {
            if (! $report instanceof ProviderScanReport) {
                throw InvalidEvidenceInputException::reportHasWrongType();
            }
            $total += \count($report->findings);
            if ($total > self::MAX_FINDINGS) {
                throw EvidenceBudgetExceededException::findingsExceeded(self::MAX_FINDINGS);
            }
            $findings = array_map(static fn(SecurityFinding $finding): string => $finding->canonicalJson(), $report->findings);
            sort($findings, SORT_STRING);
            $records[] = self::encode([
                'provider' => $report->provider, 'version' => $report->version, 'sha256' => $report->sha256,
                'scope' => $report->scope, 'status' => $report->status->value,
                'findings' => array_map(static fn(string $finding): mixed => json_decode($finding, true, 16, JSON_THROW_ON_ERROR), $findings),
            ]);
        }
        sort($records, SORT_STRING);
        $decision = new SecurityPolicyEngine()->evaluate($context->configuration, $context->policy, $scope, $reports);
        $bytes = self::encode([
            'context' => $fields, 'scope' => $scope,
            'reports' => array_map(static fn(string $record): mixed => json_decode($record, true, 16, JSON_THROW_ON_ERROR), $records),
            'decision' => $decision,
        ]);
        if (\strlen($bytes) > self::MAX_BYTES) {
            throw EvidenceBudgetExceededException::bytesExceeded(self::MAX_BYTES);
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
        if (\strlen($bytes) > self::MAX_BYTES) {
            throw EvidenceIntegrityException::documentExceedsByteBudget();
        }
        if (1 !== preg_match('/\A[0-9a-f]{64}\z/', $expectedDigest)) {
            throw EvidenceIntegrityException::independentDigestIsMalformed();
        }
        if (! hash_equals($expectedDigest, hash('sha256', $bytes))) {
            throw EvidenceIntegrityException::independentDigestDoesNotMatch();
        }

        $reports = self::reports($bytes);
        $canonical = self::create($context, $reports);
        // Exact canonical bytes reject duplicate keys, extra fields, forged decisions and context changes.
        if (! hash_equals($canonical, $bytes)) {
            throw NoncanonicalEvidenceException::differsFromRecomputation();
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
                throw InvalidEvidenceReportException::recordIsMalformed();
            }
            $total += \count($findings);
            if ($total > self::MAX_FINDINGS) {
                throw EvidenceBudgetExceededException::findingsExceeded(self::MAX_FINDINGS);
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
            throw EvidenceBudgetExceededException::bytesExceeded(self::MAX_BYTES);
        }

        try {
            $document = Decoded::array(json_decode($bytes, true, 16, JSON_THROW_ON_ERROR));
        } catch (JsonException $exception) {
            throw InvalidEvidenceJsonException::decodingFailed($exception);
        }
        $reports = Decoded::array($document['reports'] ?? null);
        if (null === $reports || ! array_is_list($reports) || \count($reports) > 64) {
            throw InvalidEvidenceReportListException::decodedListIsInvalid();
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

        return [
            'revision' => self::text(fields: $context, key: 'revision', pattern: '/\A(?:[0-9a-f]{40}|[0-9a-f]{64})\z/') ?? throw InvalidDeclaredEvidenceContextException::fieldIsMalformed(),
            'source_sha256' => self::text(fields: $context, key: 'source_sha256', pattern: '/\A[0-9a-f]{64}\z/') ?? throw InvalidDeclaredEvidenceContextException::fieldIsMalformed(),
            'dirty' => Decoded::bool($context['dirty'] ?? null) ?? throw InvalidDeclaredEvidenceContextException::fieldIsMalformed(),
            'run_id' => self::text(fields: $context, key: 'run_id', pattern: '/\A[0-9a-f]{32}\z/') ?? throw InvalidDeclaredEvidenceContextException::fieldIsMalformed(),
        ];
    }

    /**
     * A member of a decoded object that is text matching a pattern.
     *
     * @param array<array-key, mixed> $fields
     * @param non-empty-string        $pattern
     */
    private static function text(array $fields, string $key, string $pattern): ?string
    {
        $value = Decoded::string($fields[$key] ?? null);

        return null !== $value && 1 === preg_match($pattern, $value) ? $value : null;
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
        $identity = static fn(string $key): string => self::text(fields: $record, key: $key, pattern: '/\A/')
            ?? throw InvalidEvidenceReportException::identityIsMalformed();
        $origin = new ReportOrigin($identity('provider'), $identity('version'), $identity('sha256'), $identity('scope'));
        $status = ScanStatus::tryFrom($identity('status'));
        $findings = Decoded::array($record['findings'] ?? null);
        if (null === $status || null === $findings || ! array_is_list($findings)) {
            throw InvalidEvidenceReportException::statusOrFindingsAreMalformed();
        }

        return new ProviderScanReport($origin, $status, array_map(self::restoreFinding(...), $findings));
    }

    private static function restoreFinding(mixed $finding): SecurityFinding
    {
        if (! \is_array($finding)) {
            throw InvalidEvidenceFindingException::recordIsMalformed();
        }

        return SecurityFinding::fromArray(Decoded::map($finding) ?? throw InvalidEvidenceFindingException::keyIsMalformed());
    }

    private static function encode(mixed $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }
}
