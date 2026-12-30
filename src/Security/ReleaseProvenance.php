<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use InvalidArgumentException;
use JsonException;
use KaririCode\Devkit\Core\Decoded;
use KaririCode\Devkit\Exception\InvalidVerifiedAttestationException;
use KaririCode\Devkit\Exception\UnsupportedReleaseVerificationOutputException;

/**
 * Verification of a GitHub artifact attestation (SLSA build provenance in a Sigstore bundle) with a pinned
 * GitHub CLI. The CLI fetches the Sigstore trust roots and verifies the signature for the artifact and the
 * repository; this class then compares the signing certificate the CLI reports with the source the caller
 * expects. Nothing the CLI writes is repeated: a result is a fixed reason and validated certificate fields.
 *
 * @internal
 *
 * @phpstan-type Expected array{repository: string, revision: string, ref: string, workflow: string}
 * @phpstan-type Attested array{revision: string|null, ref: string|null, signer: string|null, run: string|null}
 * @phpstan-type Result array{status: string, reason: string, attested: Attested|null}
 */
final readonly class ReleaseProvenance
{
    private const string ISSUER = 'https://token.actions.githubusercontent.com';
    private const string PREDICATE = 'https://slsa.dev/provenance/v1';
    private const string REF = '~\Arefs/[A-Za-z0-9._/+-]{1,200}\z~';
    private const string SIGNER = '~\Ahttps://github\.com/[A-Za-z0-9._/-]{1,300}@refs/[A-Za-z0-9._/+-]{1,200}\z~';
    private const string RUN = '~\Ahttps://github\.com/[A-Za-z0-9._-]{1,100}/[A-Za-z0-9._-]{1,100}/actions/runs/[0-9]{1,20}/attempts/[0-9]{1,6}\z~';

    /** @param int<1, 300000> $timeoutMs Time limit of each of the two runs of the CLI */
    public function __construct(
        private PinnedProviderExecutor $executor = new PinnedProviderExecutor(),
        private int $timeoutMs = 120_000,
    ) {}

    /**
     * @param string $tool GitHub CLI executable, admitted by its SHA-256 before each of its two runs
     * @param Expected $expected
     * @return Result `passed`, `failed` when the attestation does not verify or names another source, `incomplete` when the check could not be made
     */
    public function verify(string $tool, string $toolDigest, ArtifactAttestation $attestation, array $expected): array
    {
        if ('Linux' !== PHP_OS_FAMILY) {
            return $this->result('incomplete', 'unsupported-platform');
        }
        $workspace = Workspace::create('kcode-release-', ['home']);
        if (null === $workspace) {
            return $this->result('incomplete', 'tool-error');
        }

        try {
            return $this->check(new ProviderPin($tool, $toolDigest, new ExecutionBudget($this->timeoutMs, 4_194_304)), $attestation, $expected, $workspace);
        } finally {
            Workspace::remove($workspace);
        }
    }

    /**
     * @param Expected $expected
     * @return Result
     */
    private function check(ProviderPin $tool, ArtifactAttestation $attestation, array $expected, string $workspace): array
    {
        // No inherited variable: no token, no configuration, no proxy. The CLI needs none of them for these two commands.
        $environment = [
            'PATH' => '/usr/bin:/bin', 'HOME' => $workspace . '/home', 'GH_TELEMETRY' => 'false',
            'GH_NO_UPDATE_NOTIFIER' => '1', 'GH_NO_EXTENSION_UPDATE_NOTIFIER' => '1', 'GH_PROMPT_DISABLED' => '1', 'NO_COLOR' => '1',
        ];
        $roots = $workspace . '/trusted_root.jsonl';
        $unfetched = $this->fetch($tool, $roots, $workspace, $environment);
        if (null !== $unfetched) {
            return $this->result('incomplete', $unfetched);
        }
        // The CLI reads the bundle format from the file name: one document is `.json`, one for each line is `.jsonl`.
        $copy = $workspace . (json_validate($attestation->bundle) ? '/bundle.json' : '/bundle.jsonl');
        if (false === @file_put_contents($copy, $attestation->bundle)) {
            return $this->result('incomplete', 'tool-error');
        }
        // With the trust roots in a file this run reads local files only: when it fails, the attestation did not verify.
        $verified = $this->run($tool, [
            'attestation', 'verify', $attestation->path, '--repo', $expected['repository'], '--bundle', $copy,
            '--custom-trusted-root', $roots, '--deny-self-hosted-runners', '--format', 'json',
        ], $workspace, $environment);
        if (\is_string($verified)) {
            return $this->result('incomplete', $verified);
        }
        if (1 === $verified->exitCode) {
            return $this->result('failed', 'not-verified');
        }
        if (0 !== $verified->exitCode) {
            return $this->result('incomplete', 'tool-error');
        }

        return $this->outcome($verified->stdout, $attestation->sha256, $expected);
    }

    /**
     * Fetches the Sigstore trust roots into the file the verification reads them from.
     * @param array<string, string> $environment
     * @return string|null The fixed reason the trust roots are not in the file; null when they are
     */
    private function fetch(ProviderPin $tool, string $roots, string $workspace, array $environment): ?string
    {
        $fetched = $this->run($tool, ['attestation', 'trusted-root'], $workspace, $environment);
        if (\is_string($fetched)) {
            return $fetched;
        }
        if (0 !== $fetched->exitCode || '' === $fetched->stdout || false === @file_put_contents($roots, $fetched->stdout)) {
            return 'trust-roots-unavailable';
        }

        return null;
    }

    /**
     * @param list<string> $arguments
     * @param array<string, string> $environment
     * @return BoundedResult|string A completed run, or the fixed reason there is none
     */
    private function run(ProviderPin $tool, array $arguments, string $workspace, array $environment): BoundedResult|string
    {
        $result = $this->executor->execute($tool, $arguments, $workspace, $environment);
        if ($result instanceof ExecutableAdmission) {
            return 'tool-not-admitted';
        }
        if (ExecutionOutcome::Timeout === $result->outcome) {
            return 'tool-timeout';
        }

        return ExecutionOutcome::Completed === $result->outcome ? $result : 'tool-error';
    }

    /**
     * The result of a verification the CLI completed: passed for the first attestation that meets every
     * expectation, otherwise failed for the first expectation the first attestation does not meet.
     * @param Expected $expected
     * @return Result
     */
    private function outcome(string $output, string $artifactDigest, array $expected): array
    {
        try {
            $attestations = $this->attestations($output);
        } catch (InvalidArgumentException) {
            return $this->result('incomplete', 'unsupported-output');
        }
        $mismatch = null;
        foreach ($attestations as $attestation) {
            $reason = $this->mismatch($attestation, $artifactDigest, $expected);
            if (null === $reason) {
                return $this->result('passed', 'verified', $this->attested($attestation['certificate']));
            }
            $mismatch ??= $this->result('failed', $reason, $this->attested($attestation['certificate']));
        }

        return $mismatch;
    }

    /**
     * The verified attestations of `gh attestation verify --format json`: the fields of the signing
     * certificate, and the predicate type and SHA-256 subjects of the statement.
     * @return non-empty-list<array{certificate: array<string, string>, predicate: string, subjects: list<string>}>
     */
    private function attestations(string $output): array
    {
        try {
            $entries = Decoded::array(json_decode($output, true, 64, JSON_THROW_ON_ERROR));
        } catch (JsonException $exception) {
            throw UnsupportedReleaseVerificationOutputException::malformedJson($exception);
        }
        if (null === $entries || ! array_is_list($entries) || [] === $entries || \count($entries) > 64) {
            throw UnsupportedReleaseVerificationOutputException::invalidEntryList();
        }

        return array_map($this->attestation(...), $entries);
    }

    /** @return array{certificate: array<string, string>, predicate: string, subjects: list<string>} */
    private function attestation(mixed $entry): array
    {
        $result = Decoded::array($this->member($entry, 'verificationResult'));
        $certificate = Decoded::array($this->member($this->member($result, 'signature'), 'certificate'));
        $statement = Decoded::array($this->member($result, 'statement'));
        $predicate = Decoded::string($this->member($statement, 'predicateType'));
        $subjects = Decoded::array($this->member($statement, 'subject'));
        if (null === $certificate || null === $predicate) {
            throw InvalidVerifiedAttestationException::missingCertificateOrPredicate();
        }
        if (null === $subjects || \count($subjects) > 4096) {
            throw InvalidVerifiedAttestationException::invalidSubjects();
        }

        return ['certificate' => $this->fields($certificate), 'predicate' => $predicate, 'subjects' => $this->digests($subjects)];
    }

    /**
     * @param array<array-key, mixed> $certificate
     * @return array<string, string> The fields of the certificate whose name and value are text
     */
    private function fields(array $certificate): array
    {
        $fields = [];
        foreach (array_keys($certificate) as $name) {
            if (\is_string($name) && \is_string($certificate[$name])) {
                $fields[$name] = $certificate[$name];
            }
        }

        return $fields;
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

    /**
     * @param array{certificate: array<string, string>, predicate: string, subjects: list<string>} $attestation
     * @param Expected $expected
     * @return string|null The first expectation the verified attestation does not meet
     */
    private function mismatch(array $attestation, string $artifactDigest, array $expected): ?string
    {
        $certificate = $attestation['certificate'];
        // GitHub compares owner and repository names without regard to case; everything else is exact.
        $repository = 'https://github.com/' . $expected['repository'];

        return match (true) {
            self::PREDICATE !== $attestation['predicate'] => 'predicate-mismatch',
            ! \in_array($artifactDigest, $attestation['subjects'], true) => 'subject-mismatch',
            self::ISSUER !== ($certificate['issuer'] ?? null) => 'issuer-mismatch',
            0 !== strcasecmp($certificate['sourceRepositoryURI'] ?? '', $repository) => 'repository-mismatch',
            $expected['revision'] !== ($certificate['sourceRepositoryDigest'] ?? null) => 'revision-mismatch',
            $expected['ref'] !== ($certificate['sourceRepositoryRef'] ?? null) => 'ref-mismatch',
            ! $this->signed($certificate, $repository, $expected) => 'workflow-mismatch',
            'github-hosted' !== ($certificate['runnerEnvironment'] ?? null) => 'runner-mismatch',
            default => null,
        };
    }

    /**
     * Whether the signer is the workflow file of the expected repository, ref and revision: no other workflow,
     * no other version of it.
     * @param array<string, string> $certificate
     * @param Expected $expected
     */
    private function signed(array $certificate, string $repository, array $expected): bool
    {
        $signer = $certificate['subjectAlternativeName'] ?? '';

        return 0 === strncasecmp($signer, $repository, \strlen($repository))
            && substr($signer, \strlen($repository)) === '/' . $expected['workflow'] . '@' . $expected['ref']
            && $expected['revision'] === ($certificate['buildSignerDigest'] ?? null);
    }

    /**
     * What the verified certificate says, for the report; a value that is not of the expected form is left out.
     * @param array<string, string> $certificate
     * @return Attested
     */
    private function attested(array $certificate): array
    {
        return [
            'revision' => $this->field($certificate, 'sourceRepositoryDigest', '/\A[0-9a-f]{40}\z/'),
            'ref' => $this->field($certificate, 'sourceRepositoryRef', self::REF),
            'signer' => $this->field($certificate, 'subjectAlternativeName', self::SIGNER),
            'run' => $this->field($certificate, 'runInvocationURI', self::RUN),
        ];
    }

    /**
     * @param array<string, string> $certificate
     * @param non-empty-string $pattern
     */
    private function field(array $certificate, string $name, string $pattern): ?string
    {
        $value = $certificate[$name] ?? '';

        return 1 === preg_match($pattern, $value) ? $value : null;
    }

    /**
     * @param Attested|null $attested
     * @return Result
     */
    private function result(string $status, string $reason, ?array $attested = null): array
    {
        return ['status' => $status, 'reason' => $reason, 'attested' => $attested];
    }
}
