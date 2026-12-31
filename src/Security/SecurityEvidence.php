<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use JsonException;
use KaririCode\Devkit\Core\Decoded;
use KaririCode\Devkit\Exception\EvidenceBudgetExceededException;
use KaririCode\Devkit\Exception\EvidenceIntegrityException;
use KaririCode\Devkit\Exception\InvalidDeclaredEvidenceContextException;
use KaririCode\Devkit\Exception\InvalidEvidenceFindingException;
use KaririCode\Devkit\Exception\InvalidEvidenceInputException;
use KaririCode\Devkit\Exception\InvalidEvidenceJsonException;
use KaririCode\Devkit\Exception\InvalidEvidenceReportException;
use KaririCode\Devkit\Exception\InvalidEvidenceReportListException;
use KaririCode\Devkit\Exception\InvalidProviderScanReportException;
use KaririCode\Devkit\Exception\NoncanonicalEvidenceException;
use KaririCode\Devkit\ValueObject\GitRevision;
use KaririCode\Devkit\ValueObject\Sha256;
use KaririCode\Devkit\ValueObject\ToolVersion;

/**
 * Writes and verifies the evidence of one scan: its context, the reports of the providers and the decision of the owner
 * policy. The bytes are canonical, so any change to them shows. They are no signature: whoever verifies them has to
 * know their digest from elsewhere.
 *
 * @internal
 */
final readonly class SecurityEvidence
{
    /** The largest evidence document: 8 MiB. */
    public const int MAX_BYTES = 8_388_608;

    private const int MAX_FINDINGS = 10_000;

    /** The deepest nesting that is decoded; a finding of a report is the deepest value. */
    private const int DEPTH = 16;

    /** The scope of the reports of a scan: the digest of the context they were made for. */
    public static function scope(EvidenceContext $context): Sha256
    {
        return self::digest(EvidenceContextRecord::fields($context));
    }

    /** @param list<ProviderScanReport> $reports */
    public static function create(EvidenceContext $context, array $reports): string
    {
        $fields = EvidenceContextRecord::fields($context);
        $scope = self::digest($fields);
        if (\count($reports) > SecurityConfiguration::MAX_PROVIDERS) {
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
            $findings = array_map(SecurityFindingRecord::canonicalJson(...), $report->findings);
            sort($findings, SORT_STRING);
            $records[] = self::encode([
                'provider' => $report->provider, 'version' => $report->version->text, 'sha256' => $report->sha256->digits,
                'scope' => $report->scope->digits, 'status' => $report->status->value,
                'findings' => array_map(static fn(string $finding): mixed => json_decode($finding, true, self::DEPTH, JSON_THROW_ON_ERROR), $findings),
            ]);
        }
        sort($records, SORT_STRING);
        $bytes = self::encode([
            'context' => $fields, 'scope' => $scope->digits,
            'reports' => array_map(static fn(string $record): mixed => json_decode($record, true, self::DEPTH, JSON_THROW_ON_ERROR), $records),
            'decision' => PolicyDecisionRecord::fields(new SecurityPolicyEngine()->evaluate($context->configuration, $context->policy, $scope, $reports)),
        ]);
        if (\strlen($bytes) > self::MAX_BYTES) {
            throw EvidenceBudgetExceededException::bytesExceeded(self::MAX_BYTES);
        }

        return $bytes;
    }

    /**
     * The expected digest and context must arrive through a trusted independent channel.
     * Valid evidence can contain a failed decision; verification is not approval.
     */
    public static function verify(string $bytes, Sha256 $expectedDigest, EvidenceContext $context): PolicyDecision
    {
        if (\strlen($bytes) > self::MAX_BYTES) {
            throw EvidenceIntegrityException::documentExceedsByteBudget();
        }
        if (! $expectedDigest->matches($bytes)) {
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
            $document = Decoded::array(json_decode($bytes, true, self::DEPTH, JSON_THROW_ON_ERROR));
        } catch (JsonException $exception) {
            throw InvalidEvidenceJsonException::decodingFailed($exception);
        }
        $reports = Decoded::array($document['reports'] ?? null);
        if (null === $reports || ! array_is_list($reports) || \count($reports) > SecurityConfiguration::MAX_PROVIDERS) {
            throw InvalidEvidenceReportListException::decodedListIsInvalid();
        }

        return $reports;
    }

    /** What an evidence document says it was produced for. Like reports(), this is reading, not verification. */
    public static function declaredContext(string $bytes): DeclaredContext
    {
        $context = Decoded::array(self::member(self::document($bytes), 'context')) ?? [];

        return new DeclaredContext(
            new ScannedSource(
                revision: GitRevision::tryFrom(self::text($context, 'revision') ?? '') ?? throw InvalidDeclaredEvidenceContextException::fieldIsMalformed(),
                sha256: Sha256::tryFrom(self::text($context, 'source_sha256') ?? '') ?? throw InvalidDeclaredEvidenceContextException::fieldIsMalformed(),
                dirty: Decoded::bool($context['dirty'] ?? null) ?? throw InvalidDeclaredEvidenceContextException::fieldIsMalformed(),
            ),
            runId: RunId::tryFrom(self::text($context, 'run_id') ?? '') ?? throw InvalidDeclaredEvidenceContextException::fieldIsMalformed(),
        );
    }

    /**
     * A member of a decoded object that is text; null for any other value.
     *
     * @param array<array-key, mixed> $fields
     */
    private static function text(array $fields, string $key): ?string
    {
        return Decoded::string($fields[$key] ?? null);
    }

    /** The decoded evidence document, or null when it is over the byte budget or is not JSON. */
    private static function document(string $bytes): mixed
    {
        try {
            return \strlen($bytes) > self::MAX_BYTES ? null : json_decode($bytes, true, self::DEPTH, JSON_THROW_ON_ERROR);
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
        $identity = static fn(string $key): string => self::text($record, $key) ?? throw InvalidEvidenceReportException::identityIsMalformed();
        $digest = static fn(string $key): Sha256 => Sha256::tryFrom($identity($key)) ?? throw InvalidProviderScanReportException::malformedMetadata();
        $origin = new ReportOrigin($identity('provider'), ToolVersion::tryFrom($identity('version')) ?? throw InvalidProviderScanReportException::malformedMetadata(), $digest('sha256'), $digest('scope'));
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

        return SecurityFindingReader::read(Decoded::map($finding) ?? throw InvalidEvidenceFindingException::keyIsMalformed());
    }

    /** @param array<string, mixed> $record */
    private static function digest(array $record): Sha256
    {
        return Sha256::of(self::encode($record));
    }

    private static function encode(mixed $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }
}
