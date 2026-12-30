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

/**
 * The versioned summary of one `kcode assure` run: the declared source, the effective policy, the result of
 * every control and the digests of the reports the controls left beside it.
 * The summary holds statuses and digests only, never the output of a tool. A digest is a consistency
 * check, not a signature.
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
    public static function verify(string $directory, string $digest, ScannedSource $expected, ?OwnerDocuments $documents): AssuranceDecision|SummaryRefusal
    {
        $bytes = DocumentFile::read($directory . '/' . self::FILE, self::MAX_BYTES);
        if (null === $bytes) {
            return SummaryRefusal::SummaryMissing;
        }
        if (! hash_equals($digest, hash('sha256', $bytes))) {
            return SummaryRefusal::SummaryDigestMismatch;
        }
        $document = Decoded::array(json_decode($bytes, true, self::MAX_DEPTH)) ?? [];
        $run = self::admit($bytes, $document);
        if (! $run instanceof AssuranceRun) {
            return SummaryRefusal::SummaryNotAdmitted;
        }
        if (! self::sameSource($run->source, $expected)) {
            return SummaryRefusal::ContextMismatch;
        }
        $decision = $run->decision();
        if (AssuranceRunRecord::decision($decision) !== $document['decision']) {
            return SummaryRefusal::DecisionInconsistent;
        }

        return self::reports($directory, $run, $documents) ?? $decision;
    }

    /**
     * The run of a summary, when the bytes are exactly the ones create() writes for it, whatever decision they record.
     * Exact bytes reject every other spelling of the same values, such as a field given twice.
     *
     * @param array<array-key, mixed> $document The decoded bytes
     */
    private static function admit(string $bytes, array $document): ?AssuranceRun
    {
        $run = AssuranceRunReader::read($document);
        $decision = Decoded::array($document['decision'] ?? null) ?? [];
        if (! $run instanceof AssuranceRun || ! \is_string($decision['outcome'] ?? null) || null === Decoded::stringList($decision['reasons'] ?? null)) {
            return null;
        }

        return self::encode([...AssuranceRunRecord::fields($run), 'decision' => ['outcome' => $decision['outcome'], 'reasons' => $decision['reasons']]]) === $bytes ? $run : null;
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
        $digest = filesize($path) === $report->bytes ? hash_file('sha256', $path) : false;

        return false !== $digest && hash_equals($report->sha256, $digest) ? null : SummaryRefusal::EvidenceDigestMismatch;
    }

    /** Whether both are the same revision, digest and state of the working tree. */
    private static function sameSource(ScannedSource $one, ScannedSource $other): bool
    {
        return $one->revision === $other->revision && $one->sha256 === $other->sha256 && $one->dirty === $other->dirty;
    }

    /** The status the scan evidence supports, or why it is refused: it has to be the one of the declared source. */
    private static function scan(string $path, string $digest, ScannedSource $source, ?OwnerDocuments $documents): AssuranceStatus|SummaryRefusal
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
            if (! self::sameSource($declared->source, $source)) {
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
    private static function knowledge(string $path, string $sha256, string $revision): AssuranceStatus|SummaryRefusal
    {
        $bytes = DocumentFile::read($path, ReportFile::MAX_BYTES);
        if (null === $bytes || ! DocumentFile::fits(\strlen($bytes), self::MEMORY_FACTOR)) {
            return SummaryRefusal::EvidenceNotVerified;
        }
        if (! hash_equals($sha256, hash('sha256', $bytes))) {
            return SummaryRefusal::EvidenceDigestMismatch;
        }
        $inspection = new DocumentationKnowledgeIntegrity()->inspect($bytes);
        // An export whose gates failed is still a sound export: its issues are then exactly the ones it records.
        if (! $inspection->passed && $inspection->issues !== self::issues($bytes)) {
            return SummaryRefusal::EvidenceNotVerified;
        }
        if (null !== $inspection->statedRevision && $inspection->statedRevision !== $revision) {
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
