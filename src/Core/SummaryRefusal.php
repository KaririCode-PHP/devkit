<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Core;

/**
 * Says why an assurance summary, or a report beside it, does not verify, and what that means for the caller.
 *
 * @internal
 */
enum SummaryRefusal: string
{
    case SummaryMissing = 'summary-missing';
    case SummaryDigestMismatch = 'summary-digest-mismatch';
    case SummaryNotAdmitted = 'summary-not-admitted';
    case ContextMismatch = 'context-mismatch';
    case DecisionInconsistent = 'decision-inconsistent';
    case EvidenceMissing = 'evidence-missing';
    case EvidenceDigestMismatch = 'evidence-digest-mismatch';
    case OwnerDocumentsNotAdmitted = 'owner-documents-not-admitted';
    case EvidenceContextMismatch = 'evidence-context-mismatch';
    case EvidenceNotVerified = 'evidence-not-verified';
    case EvidenceInconsistent = 'evidence-inconsistent';

    private const array EXPLANATIONS = [
        self::SummaryMissing->value => 'The directory holds no assurance.json of at most 1 MiB.',
        self::SummaryDigestMismatch->value => 'assurance.json is not the file --sha256 names. Pass the digest the run printed, carried apart from the file.',
        self::SummaryNotAdmitted->value => 'assurance.json is not a summary this DevKit release writes.',
        self::ContextMismatch->value => 'The summary was produced for another revision, source digest or state than the one given.',
        self::DecisionInconsistent->value => 'The decision the summary records does not follow from the results it records.',
        self::EvidenceMissing->value => 'A report the summary names is not in the directory.',
        self::EvidenceDigestMismatch->value => 'A report in the directory is not the file the summary names.',
        self::OwnerDocumentsNotAdmitted->value => 'The summary names scan evidence, which is verified with the owner configuration and policy: pass the four --security options.',
        self::EvidenceContextMismatch->value => 'A report was produced for another source than the summary.',
        self::EvidenceNotVerified->value => 'A report does not verify: it is not the unmodified output of its command, or it was produced under other owner documents.',
        self::EvidenceInconsistent->value => 'A report says something else than the result the summary records for its control.',
    ];

    public function explanation(): string
    {
        return self::EXPLANATIONS[$this->value];
    }
}
