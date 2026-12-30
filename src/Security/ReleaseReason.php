<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

/**
 * Why a control of a release admission ended as it did. Each reason belongs to one status, and one that is no pass
 * names what to do about it. The text is fixed: nothing a tool or a file said is repeated.
 *
 * @internal
 */
enum ReleaseReason: string
{
    case ChecksumMatch = 'sha256-match';
    case Verified = 'verified';
    case NoBlockingFindings = 'no-blocking-findings';
    case Complete = 'complete';
    case AllIdentified = 'all-identified';
    case NotAllIdentified = 'not-all-identified';
    case ChecksumMismatch = 'sha256-mismatch';
    case NotVerified = 'not-verified';
    case PredicateMismatch = 'predicate-mismatch';
    case SubjectMismatch = 'subject-mismatch';
    case IssuerMismatch = 'issuer-mismatch';
    case RepositoryMismatch = 'repository-mismatch';
    case RevisionMismatch = 'revision-mismatch';
    case RefMismatch = 'ref-mismatch';
    case WorkflowMismatch = 'workflow-mismatch';
    case RunnerMismatch = 'runner-mismatch';
    case BlockingFindings = 'blocking-findings';
    case ArtifactUnreadable = 'artifact-unreadable';
    case ChecksumNotAdmitted = 'checksum-not-admitted';
    case BundleMissing = 'bundle-missing';
    case UnsupportedPlatform = 'unsupported-platform';
    case ToolNotAdmitted = 'tool-not-admitted';
    case ToolTimeout = 'tool-timeout';
    case ToolError = 'tool-error';
    case TrustRootsUnavailable = 'trust-roots-unavailable';
    case UnsupportedOutput = 'unsupported-output';
    case EvidenceMissing = 'evidence-missing';
    case OwnerDocumentsNotAdmitted = 'owner-documents-not-admitted';
    case EvidenceDigestMismatch = 'evidence-digest-mismatch';
    case EvidenceRevisionMismatch = 'evidence-revision-mismatch';
    case EvidenceUncommittedChanges = 'evidence-uncommitted-changes';
    case EvidenceNotVerified = 'evidence-not-verified';
    case SecurityFloorIncomplete = 'security-floor-incomplete';
    case ScanIncomplete = 'scan-incomplete';
    case AuditNotPerformed = 'audit-not-performed';
    case SbomNotAdmitted = 'sbom-not-admitted';
    case UnresolvedRequirements = 'unresolved-requirements';
    case EvidenceMismatch = 'evidence-mismatch';

    private const string OTHER_ATTESTATION = 'The verified attestation is not SLSA build provenance of these bytes, issued by GitHub Actions for the expected repository on a GitHub-hosted runner. Do not publish the artifact.';

    private const array REMEDIATION = [
        self::ArtifactUnreadable->value => 'The artifact could not be read. Pass the path of the regular file that is to be released.',
        self::ChecksumNotAdmitted->value => 'The checksum file was not usable. It must be sha256sum output of at most 64 KiB with exactly one entry named as the artifact file, for example the output of "sha256sum kcode.phar" run in the directory of the artifact.',
        self::ChecksumMismatch->value => 'The artifact is not the file the checksum was written for. Do not publish it: take the artifact and its checksum from the same build, or build again.',
        self::BundleMissing->value => 'No attestation was read. Pass the Sigstore bundle the build workflow wrote for this artifact (the bundle-path output of actions/attest, or a file of "gh attestation download"), of at most 4 MiB.',
        self::UnsupportedPlatform->value => 'Provenance is verified on Linux only. Run the gate on a Linux host or runner.',
        self::ToolNotAdmitted->value => 'The GitHub CLI was not admitted. --gh must be the canonical absolute path of a regular executable file that only its owner can write, and --gh-sha256 its SHA-256.',
        self::ToolTimeout->value => 'The GitHub CLI exceeded its time limit of two minutes. Run the gate again; if it repeats, check the connection to tuf-repo-cdn.sigstore.dev and tuf-repo.github.com.',
        self::ToolError->value => 'The GitHub CLI could not be run or ended unexpectedly. Check that --gh is a GitHub CLI release with "gh attestation trusted-root" and that the temporary directory is writable.',
        self::TrustRootsUnavailable->value => 'The Sigstore trust roots could not be fetched. The gate needs HTTPS access to tuf-repo-cdn.sigstore.dev and tuf-repo.github.com; run it again when they can be reached.',
        self::UnsupportedOutput->value => 'The GitHub CLI reported the verification in a form this DevKit release does not read. Use a GitHub CLI release this command is validated with.',
        self::NotVerified->value => 'The attestation does not verify for this artifact and repository: the artifact was changed after it was attested, the bundle belongs to another artifact or repository, it was signed on a self-hosted runner, or it is not a valid Sigstore bundle. Do not publish the artifact; build and attest it again in the release workflow.',
        self::PredicateMismatch->value => self::OTHER_ATTESTATION,
        self::SubjectMismatch->value => self::OTHER_ATTESTATION,
        self::IssuerMismatch->value => self::OTHER_ATTESTATION,
        self::RepositoryMismatch->value => self::OTHER_ATTESTATION,
        self::RunnerMismatch->value => self::OTHER_ATTESTATION,
        self::RevisionMismatch->value => 'The attestation was issued for another source revision than --revision. Do not publish the artifact as a build of that revision: attest a build of the expected revision, or correct --revision.',
        self::RefMismatch->value => 'The attestation was issued for another ref than --ref. Attest a build of the expected ref, or correct --ref.',
        self::WorkflowMismatch->value => 'The attestation was not signed by the workflow file --workflow names, at the expected ref and revision. Attest the artifact in that workflow, or correct --workflow.',
        self::EvidenceMissing->value => 'No scan evidence was read. Run "kcode security:scan" on the candidate revision with --json and pass that file, of at most 8 MiB.',
        self::OwnerDocumentsNotAdmitted->value => 'The configuration or the policy was not admitted: each file must exist, hold at most 64 KiB, match its SHA-256 and follow its schema.',
        self::EvidenceDigestMismatch->value => 'The evidence file is not the one --evidence-sha256 names. Pass the evidence the scan wrote together with the SHA-256 its summary printed, carried apart from the file.',
        self::EvidenceRevisionMismatch->value => 'The evidence was produced for another revision than --revision. Run "kcode security:scan" on the candidate revision.',
        self::EvidenceUncommittedChanges->value => 'The evidence was produced for a checkout with uncommitted changes. Run "kcode security:scan --state=clean" on a clean checkout of the candidate revision.',
        self::EvidenceNotVerified->value => 'The evidence does not verify under this configuration and policy: it was produced with other owner documents, or it is not the unmodified output of "kcode security:scan".',
        self::SecurityFloorIncomplete->value => 'For an official KaririCode release, require both dependency audits, Psalm taint, Gitleaks, a code rule provider and a configuration rule provider, an inventoried toolchain, and a medium-or-stricter policy.',
        self::ScanIncomplete->value => 'A required provider of the scan is missing or did not complete. Read the summary of that "kcode security:scan" run, fix what it names and scan again.',
        self::AuditNotPerformed->value => 'The evidence holds no completed dependency audit for every lock of the inventory. Configure composer-audit, and composer-audit-toolchain when the project has a toolchain lock, and scan again.',
        self::BlockingFindings->value => 'The scan holds findings that block under the policy. "kcode security:scan" lists them and "kcode security:dependencies" names the affected packages; fix them and scan again.',
        self::SbomNotAdmitted->value => 'The SBOM was not admitted. Pass the CycloneDX 1.5 file "kcode sbom" of this DevKit release wrote for the candidate revision, of at most 16 MiB.',
        self::UnresolvedRequirements->value => 'The inventory holds requirements no locked package satisfies, so it does not describe everything the project needs. Bring the locks in line with their manifests and write the SBOM again.',
        self::EvidenceMismatch->value => 'The evidence holds findings for packages the SBOM does not list: the two were not produced from the same locks. Produce both from the candidate revision.',
    ];

    /** The status the reason belongs to. A reason not named here says why the control could not be evaluated. */
    public function status(): ControlStatus
    {
        return match ($this) {
            self::ChecksumMatch, self::Verified, self::NoBlockingFindings, self::Complete => ControlStatus::Passed,
            self::AllIdentified, self::NotAllIdentified => ControlStatus::Reported,
            self::ChecksumMismatch, self::NotVerified, self::BlockingFindings,
            self::PredicateMismatch, self::SubjectMismatch, self::IssuerMismatch, self::RepositoryMismatch,
            self::RevisionMismatch, self::RefMismatch, self::WorkflowMismatch, self::RunnerMismatch => ControlStatus::Failed,
            default => ControlStatus::Incomplete,
        };
    }

    /** What to do about a control that did not pass; null for one that did, or that only reports. */
    public function remediation(): ?string
    {
        return self::REMEDIATION[$this->value] ?? null;
    }
}
