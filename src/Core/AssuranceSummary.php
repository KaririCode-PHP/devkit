<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

use InvalidArgumentException;
use KaririCode\Devkit\Exception\AssuranceSummaryBudgetException;
use KaririCode\Devkit\Security\DocumentFile;
use KaririCode\Devkit\Security\EvidenceContext;
use KaririCode\Devkit\Security\PolicyOutcome;
use KaririCode\Devkit\Security\ScannedSource;
use KaririCode\Devkit\Security\SecurityEvidence;
use KaririCode\Devkit\ValueObject\GitRevision;
use KaririCode\Devkit\ValueObject\Sha256;

/**
 * Writes and verifies the versioned summary of one `kcode assure` run: the declared source, the effective policy, the
 * result of every control and the digests of the reports the controls left beside it.
 *
 * The summary holds statuses and digests only, never the output of a tool. A digest is a consistency check, not a
 * signature.
 *
 * @internal
 */
final readonly class AssuranceSummary
{
    public const string FILE = 'assurance.json';

    /** The largest summary that is written and read: 1 MiB. */
    private const int MAX_BYTES = 1_048_576;

    /** The deepest nesting that is decoded. */
    private const int MAX_DEPTH = 16;

    /** Memory reserved for inspecting a knowledge export, as a multiple of its size. */
    private const int MEMORY_FACTOR = 12;

    /**
     * The canonical bytes of the summary.
     * @throws InvalidArgumentException When the summary would be larger than a consumer reads
     */
    public static function create(AssuranceRun $run): string
    {
        $bytes = self::encode(AssuranceRunRecord::fields($run));
        if (\strlen($bytes) > self::MAX_BYTES) {
            throw AssuranceSummaryBudgetException::bytesExceeded();
        }

        return $bytes;
    }

    /**
     * Checks a summary and the reports beside it against a digest and a source the consumer obtained apart from
     * them. A verified summary can still record a failed or incomplete decision: verification is not approval.
     * @param OwnerDocuments|null $documents What security evidence is verified against; null when the consumer has none
     * @return AssuranceDecision|SummaryRefusal The decision the summary records, or why it does not verify
     */
    public static function verify(string $directory, Sha256 $digest, ScannedSource $expected, ?OwnerDocuments $documents): AssuranceDecision|SummaryRefusal
    {
        $bytes = DocumentFile::read($directory . '/' . self::FILE, self::MAX_BYTES);
        if (null === $bytes) {
            return SummaryRefusal::SummaryMissing;
        }
        if (! $digest->matches($bytes)) {
            return SummaryRefusal::SummaryDigestMismatch;
        }
        $document = Decoded::array(json_decode($bytes, true, self::MAX_DEPTH)) ?? [];
        $run = self::admit($bytes, $document, $expected);
        if (! $run instanceof AssuranceRun) {
            return SummaryRefusal::SummaryNotAdmitted;
        }
        if (AssuranceRunRecord::source($expected) !== $document['context']) {
            return SummaryRefusal::ContextMismatch;
        }
        $decision = $run->decision();
        if (AssuranceRunRecord::decision($decision) !== $document['decision']) {
            return SummaryRefusal::DecisionInconsistent;
        }

        return self::reports($directory, $run, $documents) ?? $decision;
    }

    /**
     * The run of a summary, when the bytes are exactly the ones create() writes for it, whatever source they name and
     * whatever decision they record: verify() compares those two. Exact bytes reject every other spelling of the same
     * values, such as a field given twice.
     *
     * @param array<array-key, mixed> $document The decoded bytes
     */
    private static function admit(string $bytes, array $document, ScannedSource $expected): ?AssuranceRun
    {
        $run = AssuranceRunReader::read($document, $expected);
        $source = Decoded::array($document['context'] ?? null) ?? [];
        $decision = Decoded::array($document['decision'] ?? null) ?? [];
        if (! $run instanceof AssuranceRun || ! self::isSource($source) || ! self::isDecision($decision)) {
            return null;
        }

        return self::encode([...AssuranceRunRecord::fields($run), 'context' => $source, 'decision' => $decision]) === $bytes ? $run : null;
    }

    /** @param array<array-key, mixed> $source */
    private static function isSource(array $source): bool
    {
        return ['revision', 'source_sha256', 'dirty'] === array_keys($source) && \is_string($source['revision']) && \is_string($source['source_sha256']) && \is_bool($source['dirty']);
    }

    /** @param array<array-key, mixed> $decision */
    private static function isDecision(array $decision): bool
    {
        return ['outcome', 'reasons'] === array_keys($decision) && \is_string($decision['outcome']) && null !== Decoded::stringList($decision['reasons']);
    }

    /**
     * Why a report the summary names does not hold what the summary records for its control; null when every
     * report does.
     */
    private static function reports(string $directory, AssuranceRun $run, ?OwnerDocuments $documents): ?SummaryRefusal
    {
        foreach ($run->results as $result) {
            foreach ($result->evidence as $report) {
                $path = $directory . '/' . $report->file->value;
                $status = self::changed($path, $report) ?? match ($report->file) {
                    ReportFile::SecurityEvidence => self::scan($path, $report->sha256, $run->source, $documents),
                    ReportFile::Knowledge => self::knowledge($path, $report->sha256, $run->source->revision),
                    // Nothing in the other reports is read, so they agree with the result.
                    default => $result->reason->status(),
                };
                if ($status !== $result->reason->status()) {
                    return $status instanceof SummaryRefusal ? $status : SummaryRefusal::EvidenceInconsistent;
                }
            }
        }

        return null;
    }

    /** Why the file at the path is not the report the summary records; null when it is. */
    private static function changed(string $path, RecordedReport $report): ?SummaryRefusal
    {
        if (! is_file($path) || is_link($path)) {
            return SummaryRefusal::EvidenceMissing;
        }

        // The size is compared first, so a file that grew is not hashed.
        $digest = filesize($path) === $report->bytes ? Sha256::ofFile($path) : null;

        return $digest instanceof Sha256 && $digest->equals($report->sha256) ? null : SummaryRefusal::EvidenceDigestMismatch;
    }

    /** The status the scan evidence supports, or why it is refused: it has to be the one of the declared source. */
    private static function scan(string $path, Sha256 $digest, ScannedSource $source, ?OwnerDocuments $documents): AssuranceStatus|SummaryRefusal
    {
        if (! $documents instanceof OwnerDocuments) {
            return SummaryRefusal::OwnerDocumentsNotAdmitted;
        }
        $bytes = DocumentFile::read($path, SecurityEvidence::MAX_BYTES);
        if (null === $bytes) {
            return SummaryRefusal::EvidenceNotVerified;
        }

        try {
            $declared = SecurityEvidence::declaredContext($bytes);
            if (! $declared->source->equals($source)) {
                return SummaryRefusal::EvidenceContextMismatch;
            }
            $decision = SecurityEvidence::verify($bytes, $digest, new EvidenceContext($documents->configuration, $documents->policy, $declared->source, $declared->runId));
        } catch (InvalidArgumentException) {
            return SummaryRefusal::EvidenceNotVerified;
        }

        return match ($decision->outcome()) {
            PolicyOutcome::Passed => AssuranceStatus::Passed,
            PolicyOutcome::Failed => AssuranceStatus::Failed,
            PolicyOutcome::Incomplete => AssuranceStatus::Error,
        };
    }

    /**
     * The status the knowledge export supports, or why it is refused.
     * The export is read again to be inspected, so the digest is checked on the bytes inspected: the file could
     * have been replaced since it was hashed.
     */
    private static function knowledge(string $path, Sha256 $sha256, GitRevision $revision): AssuranceStatus|SummaryRefusal
    {
        $bytes = DocumentFile::read($path, ReportFile::MAX_BYTES);
        if (null === $bytes || ! DocumentFile::fits(\strlen($bytes), self::MEMORY_FACTOR)) {
            return SummaryRefusal::EvidenceNotVerified;
        }
        if (! $sha256->matches($bytes)) {
            return SummaryRefusal::EvidenceDigestMismatch;
        }
        $inspection = new DocumentationKnowledgeIntegrity()->inspect($bytes);
        // An export whose gates failed is still a sound export: its issues are then exactly the ones it records.
        if (! $inspection->passed && $inspection->issues !== self::issues($bytes)) {
            return SummaryRefusal::EvidenceNotVerified;
        }
        if (null !== $inspection->statedRevision && $inspection->statedRevision !== $revision->digits) {
            return SummaryRefusal::EvidenceContextMismatch;
        }

        return $inspection->passed ? AssuranceStatus::Passed : AssuranceStatus::Failed;
    }

    /** The issues a knowledge export records, as it records them. */
    private static function issues(string $bytes): mixed
    {
        return Decoded::array(json_decode($bytes, true))['issues'] ?? null;
    }

    /** @param array<string, mixed> $document */
    private static function encode(array $document): string
    {
        return json_encode($document, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n";
    }
}
