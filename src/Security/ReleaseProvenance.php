<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use InvalidArgumentException;
use JsonException;
use KaririCode\Devkit\Core\Decoded;
use KaririCode\Devkit\Exception\InvalidVerifiedAttestationException;
use KaririCode\Devkit\Exception\UnsupportedReleaseVerificationOutputException;
use KaririCode\Devkit\ValueObject\GitRevision;
use KaririCode\Devkit\ValueObject\Sha256;

/**
 * Verification of a GitHub artifact attestation (SLSA build provenance in a Sigstore bundle) with a pinned
 * GitHub CLI. The CLI fetches the Sigstore trust roots and verifies the signature for the artifact and the
 * repository; this class then compares the signing certificate the CLI reports with the source the caller
 * expects. Nothing the CLI writes is repeated: a result is a fixed reason and validated certificate fields.
 *
 * @internal
 */
final readonly class ReleaseProvenance
{
    /** Time limit of each of the two runs of the CLI, unless the caller gives another. */
    private const int TIMEOUT_MS = 120_000;

    /** The most a run of the CLI may print: 4 MiB. */
    private const int OUTPUT_BYTES = 4_194_304;

    /** The deepest nesting that is decoded. */
    private const int MAX_DEPTH = 64;

    private const int MAX_ATTESTATIONS = 64;
    private const int MAX_SUBJECTS = 4096;
    private const string ISSUER = 'https://token.actions.githubusercontent.com';
    private const string PREDICATE = 'https://slsa.dev/provenance/v1';
    private const string HOSTED_RUNNER = 'github-hosted';
    private const string REF = '~\Arefs/[A-Za-z0-9._/+-]{1,200}\z~';
    private const string SIGNER = '~\Ahttps://github\.com/[A-Za-z0-9._/-]{1,300}@refs/[A-Za-z0-9._/+-]{1,200}\z~';
    private const string RUN = '~\Ahttps://github\.com/[A-Za-z0-9._-]{1,100}/[A-Za-z0-9._-]{1,100}/actions/runs/[0-9]{1,20}/attempts/[0-9]{1,6}\z~';

    /** @param int<1, 300000> $timeoutMs Time limit of each of the two runs of the CLI */
    public function __construct(
        private PinnedProviderExecutor $executor = new PinnedProviderExecutor(),
        private int $timeoutMs = self::TIMEOUT_MS,
    ) {}

    /**
     * Whether the attestation verifies and names the expected build. The reason says which of the two it was that
     * did not hold, or why the check could not be made.
     * @param string $tool GitHub CLI executable, admitted by its SHA-256 before each of its two runs
     */
    public function verify(string $tool, Sha256 $toolDigest, ArtifactAttestation $attestation, ExpectedBuild $expected): ProvenanceVerification
    {
        if ('Linux' !== PHP_OS_FAMILY) {
            return new ProvenanceVerification(ReleaseReason::UnsupportedPlatform);
        }
        $workspace = Workspace::create('kcode-release-', ['home']);
        if (null === $workspace) {
            return new ProvenanceVerification(ReleaseReason::ToolError);
        }

        try {
            return $this->check(new ProviderPin($tool, $toolDigest, new ExecutionBudget($this->timeoutMs, self::OUTPUT_BYTES)), $attestation, $expected, $workspace);
        } finally {
            Workspace::remove($workspace);
        }
    }

    private function check(ProviderPin $tool, ArtifactAttestation $attestation, ExpectedBuild $expected, string $workspace): ProvenanceVerification
    {
        // No inherited variable: no token, no configuration, no proxy. The CLI needs none of them for these two commands.
        $environment = [
            'PATH' => '/usr/bin:/bin', 'HOME' => $workspace . '/home', 'GH_TELEMETRY' => 'false',
            'GH_NO_UPDATE_NOTIFIER' => '1', 'GH_NO_EXTENSION_UPDATE_NOTIFIER' => '1', 'GH_PROMPT_DISABLED' => '1', 'NO_COLOR' => '1',
        ];
        $roots = $workspace . '/trusted_root.jsonl';
        $unfetched = $this->fetch($tool, $roots, $workspace, $environment);
        if ($unfetched instanceof ReleaseReason) {
            return new ProvenanceVerification($unfetched);
        }
        // The CLI reads the bundle format from the file name: one document is `.json`, one for each line is `.jsonl`.
        $copy = $workspace . (json_validate($attestation->bundle) ? '/bundle.json' : '/bundle.jsonl');
        if (false === @file_put_contents($copy, $attestation->bundle)) {
            return new ProvenanceVerification(ReleaseReason::ToolError);
        }
        // With the trust roots in a file this run reads local files only: when it fails, the attestation did not verify.
        $verified = $this->run($tool, [
            'attestation', 'verify', $attestation->path, '--repo', $expected->repository, '--bundle', $copy,
            '--custom-trusted-root', $roots, '--deny-self-hosted-runners', '--format', 'json',
        ], $workspace, $environment);
        if ($verified instanceof ReleaseReason) {
            return new ProvenanceVerification($verified);
        }
        if (0 !== $verified->exitCode) {
            return new ProvenanceVerification(1 === $verified->exitCode ? ReleaseReason::NotVerified : ReleaseReason::ToolError);
        }

        return $this->outcome($verified->stdout, $attestation->sha256, $expected);
    }

    /**
     * Fetches the Sigstore trust roots into the file the verification reads them from.
     * @param array<string, string> $environment
     * @return ReleaseReason|null Why the trust roots are not in the file; null when they are
     */
    private function fetch(ProviderPin $tool, string $roots, string $workspace, array $environment): ?ReleaseReason
    {
        $fetched = $this->run($tool, ['attestation', 'trusted-root'], $workspace, $environment);
        if ($fetched instanceof ReleaseReason) {
            return $fetched;
        }
        if (0 !== $fetched->exitCode || '' === $fetched->stdout || false === @file_put_contents($roots, $fetched->stdout)) {
            return ReleaseReason::TrustRootsUnavailable;
        }

        return null;
    }

    /**
     * @param list<string> $arguments
     * @param array<string, string> $environment
     * @return BoundedResult|ReleaseReason A completed run, or why there is none
     */
    private function run(ProviderPin $tool, array $arguments, string $workspace, array $environment): BoundedResult|ReleaseReason
    {
        $result = $this->executor->execute($tool, $arguments, $workspace, $environment);
        if ($result instanceof ExecutableAdmission) {
            return ReleaseReason::ToolNotAdmitted;
        }

        return match ($result->outcome) {
            ExecutionOutcome::Completed => $result,
            ExecutionOutcome::Timeout => ReleaseReason::ToolTimeout,
            default => ReleaseReason::ToolError,
        };
    }

    /**
     * What a verification the CLI completed comes to: verified by the first attestation that meets every
     * expectation, otherwise the first expectation the first attestation does not meet.
     */
    private function outcome(string $output, Sha256 $artifactDigest, ExpectedBuild $expected): ProvenanceVerification
    {
        try {
            $attestations = $this->attestations($output);
        } catch (InvalidArgumentException) {
            return new ProvenanceVerification(ReleaseReason::UnsupportedOutput);
        }
        $mismatch = null;
        foreach ($attestations as $attestation) {
            $reason = $this->mismatch($attestation, $artifactDigest, $expected);
            if (! $reason instanceof ReleaseReason) {
                return new ProvenanceVerification(ReleaseReason::Verified, $this->attested($attestation->certificate));
            }
            $mismatch ??= new ProvenanceVerification($reason, $this->attested($attestation->certificate));
        }

        return $mismatch;
    }

    /** @return non-empty-list<VerifiedAttestation> The verified attestations of `gh attestation verify --format json` */
    private function attestations(string $output): array
    {
        try {
            $entries = Decoded::array(json_decode($output, true, self::MAX_DEPTH, JSON_THROW_ON_ERROR));
        } catch (JsonException $exception) {
            throw UnsupportedReleaseVerificationOutputException::malformedJson($exception);
        }
        if (null === $entries || ! array_is_list($entries) || [] === $entries || \count($entries) > self::MAX_ATTESTATIONS) {
            throw UnsupportedReleaseVerificationOutputException::invalidEntryList();
        }

        return array_map($this->attestation(...), $entries);
    }

    private function attestation(mixed $entry): VerifiedAttestation
    {
        $result = Decoded::array($this->member($entry, 'verificationResult'));
        $certificate = Decoded::array($this->member($this->member($result, 'signature'), 'certificate'));
        $statement = Decoded::array($this->member($result, 'statement'));
        $predicate = Decoded::string($this->member($statement, 'predicateType'));
        $subjects = Decoded::array($this->member($statement, 'subject'));
        if (null === $certificate || null === $predicate) {
            throw InvalidVerifiedAttestationException::missingCertificateOrPredicate();
        }
        if (null === $subjects || \count($subjects) > self::MAX_SUBJECTS) {
            throw InvalidVerifiedAttestationException::invalidSubjects();
        }

        return new VerifiedAttestation($this->certificate($certificate), $predicate, $this->digests($subjects));
    }

    /** @param array<array-key, mixed> $fields */
    private function certificate(array $fields): SigningCertificate
    {
        $text = static fn(string $name): ?string => Decoded::string($fields[$name] ?? null);

        return new SigningCertificate(
            issuer: $text('issuer'),
            repository: $text('sourceRepositoryURI'),
            revision: $text('sourceRepositoryDigest'),
            ref: $text('sourceRepositoryRef'),
            signer: $text('subjectAlternativeName'),
            signerRevision: $text('buildSignerDigest'),
            runner: $text('runnerEnvironment'),
            run: $text('runInvocationURI'),
        );
    }

    /**
     * @param array<array-key, mixed> $subjects
     * @return list<string> The SHA-256 digests the subjects of the statement name
     */
    private function digests(array $subjects): array
    {
        return Decoded::strings(array_map(fn(mixed $subject): mixed => $this->member($this->member($subject, 'digest'), 'sha256'), $subjects));
    }

    /** The member of an object of the output; null when it is missing, or the value is no object. */
    private function member(mixed $object, string $name): mixed
    {
        return \is_array($object) ? $object[$name] ?? null : null;
    }

    /** The first expectation the verified attestation does not meet. */
    private function mismatch(VerifiedAttestation $attestation, Sha256 $artifactDigest, ExpectedBuild $expected): ?ReleaseReason
    {
        $certificate = $attestation->certificate;
        // GitHub compares owner and repository names without regard to case; everything else is exact.
        $repository = 'https://github.com/' . $expected->repository;

        return match (true) {
            self::PREDICATE !== $attestation->predicate => ReleaseReason::PredicateMismatch,
            ! \in_array($artifactDigest->digits, $attestation->subjects, true) => ReleaseReason::SubjectMismatch,
            self::ISSUER !== $certificate->issuer => ReleaseReason::IssuerMismatch,
            0 !== strcasecmp($certificate->repository ?? '', $repository) => ReleaseReason::RepositoryMismatch,
            $expected->revision->digits !== $certificate->revision => ReleaseReason::RevisionMismatch,
            $expected->ref !== $certificate->ref => ReleaseReason::RefMismatch,
            ! $this->signed($certificate, $repository, $expected) => ReleaseReason::WorkflowMismatch,
            self::HOSTED_RUNNER !== $certificate->runner => ReleaseReason::RunnerMismatch,
            default => null,
        };
    }

    /**
     * Whether the signer is the workflow file of the expected repository, ref and revision: no other workflow,
     * no other version of it.
     */
    private function signed(SigningCertificate $certificate, string $repository, ExpectedBuild $expected): bool
    {
        $signer = $certificate->signer ?? '';

        return 0 === strncasecmp($signer, $repository, \strlen($repository))
            && substr($signer, \strlen($repository)) === '/' . $expected->workflow . '@' . $expected->ref
            && $expected->revision->digits === $certificate->signerRevision;
    }

    /** What the verified certificate says, for the report; a value that is not of the expected form is left out. */
    private function attested(SigningCertificate $certificate): AttestedBuild
    {
        return new AttestedBuild(
            revision: GitRevision::trySha1($certificate->revision ?? ''),
            ref: $this->shown($certificate->ref, self::REF),
            signer: $this->shown($certificate->signer, self::SIGNER),
            run: $this->shown($certificate->run, self::RUN),
        );
    }

    /** @param non-empty-string $pattern */
    private function shown(?string $value, string $pattern): ?string
    {
        return 1 === preg_match($pattern, $value ?? '') ? $value : null;
    }
}
