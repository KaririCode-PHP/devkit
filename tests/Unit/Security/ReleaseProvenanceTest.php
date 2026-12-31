<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Security;

use KaririCode\Devkit\Security\ArtifactAttestation;
use KaririCode\Devkit\Security\AttestedBuild;
use KaririCode\Devkit\Security\BoundedExecutor;
use KaririCode\Devkit\Security\ControlStatus;
use KaririCode\Devkit\Security\ExecutableVerifier;
use KaririCode\Devkit\Security\ExpectedBuild;
use KaririCode\Devkit\Security\PinnedProviderExecutor;
use KaririCode\Devkit\Security\ProvenanceVerification;
use KaririCode\Devkit\Security\ReleaseProvenance;
use KaririCode\Devkit\Security\ReleaseReason;
use KaririCode\Devkit\Security\SigningCertificate;
use KaririCode\Devkit\Security\VerifiedAttestation;
use KaririCode\Devkit\Security\Workspace;
use KaririCode\Devkit\ValueObject\GitRevision;
use KaririCode\Devkit\ValueObject\Sha256;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The verification contract with a stand-in for the GitHub CLI that answers the two commands the class
 * runs. What the real CLI verifies is covered by tests/supply-chain-real.php with --gh and --archive.
 */
#[CoversClass(ReleaseProvenance::class)]
#[CoversClass(ArtifactAttestation::class)]
#[CoversClass(Workspace::class)]
#[CoversClass(AttestedBuild::class)]
#[CoversClass(ExpectedBuild::class)]
#[CoversClass(ProvenanceVerification::class)]
#[CoversClass(SigningCertificate::class)]
#[CoversClass(VerifiedAttestation::class)]
final class ReleaseProvenanceTest extends TestCase
{
    private const string REVISION = 'eb14bc4cb0cf759a6d22870cbfe545a08c69852e';
    private const string DIGEST = '5f70bf18a086007016e948b04aed3b82103a36bea41755b6cddfaf10ace3c6ef';
    private const string REPOSITORY = 'https://github.com/KaririCode-PHP/devkit';
    private const string SIGNER = self::REPOSITORY . '/.github/workflows/ci.yml@refs/heads/main';
    private const string RUN = self::REPOSITORY . '/actions/runs/48110666323/attempts/1';
    private const array ATTESTED = ['revision' => self::REVISION, 'ref' => 'refs/heads/main', 'signer' => self::SIGNER, 'run' => self::RUN];

    private string $directory;
    private string $tool;
    private string $digest;

    protected function setUp(): void
    {
        if ('Linux' !== PHP_OS_FAMILY) {
            $this->markTestSkipped('Provenance verification supports Linux only.');
        }
        $this->directory = (string) Workspace::create('kcode-provenance-test-');
        $this->assertDirectoryExists($this->directory);
        $this->tool = $this->directory . '/gh';
        // Arguments of `attestation verify`: $3 artifact, $5 repository, $7 bundle, $9 trust roots.
        file_put_contents($this->tool, <<<'SH'
            #!/bin/sh
            here=$(dirname "$0")
            printf '%s\n' "$*" >> "$here/calls"
            env > "$here/environment"
            pwd > "$here/directory"
            echo 'the tool said this on stderr' >&2
            case "$1 $2" in
              'attestation trusted-root')
                [ -f "$here/roots.status" ] && exit "$(cat "$here/roots.status")"
                [ -f "$here/bundle.blocked" ] && mkdir bundle.json
                [ -f "$here/roots.empty" ] || echo '{"mediaType":"application/vnd.dev.sigstore.trustedroot+json;version=0.1"}'
                ;;
              'attestation verify')
                [ -f "$here/slow" ] && sleep 5
                cp "$7" "$here/$(basename "$7")"
                cp "$9" "$here/roots"
                [ -f "$here/verify.json" ] && cat "$here/verify.json"
                [ -f "$here/verify.status" ] && exit "$(cat "$here/verify.status")"
                ;;
            esac
            exit 0

            SH);
        chmod($this->tool, 0o700);
        $this->digest = (string) hash_file('sha256', $this->tool);
        $this->answer($this->attestation());
    }

    protected function tearDown(): void
    {
        if (isset($this->directory)) {
            Workspace::remove($this->directory);
        }
    }

    #[Test]
    public function passesAnAttestationOfTheExpectedSourceAndReportsWhatItsCertificateSays(): void
    {
        $this->assertSame([ReleaseReason::Verified, self::ATTESTED], $this->verify());
    }

    #[Test]
    public function runsTheToolTwiceWithFixedArgumentsAPrivateHomeAndNoInheritedVariable(): void
    {
        putenv('GH_TOKEN=not-for-the-tool');
        putenv('KCODE_TEST_MARKER=inherited');

        try {
            $this->verify('{"mediaType":"bundle"}');
        } finally {
            putenv('GH_TOKEN');
            putenv('KCODE_TEST_MARKER');
        }
        $workspace = trim((string) file_get_contents($this->directory . '/directory'));
        $this->assertMatchesRegularExpression('~\A' . preg_quote(sys_get_temp_dir(), '~') . '/kcode-release-[0-9a-f]{16}\z~', $workspace);
        $this->assertSame(
            "attestation trusted-root\n"
            . \sprintf("attestation verify %s/artifact --repo KaririCode-PHP/devkit --bundle %s/bundle.json --custom-trusted-root %s/trusted_root.jsonl --deny-self-hosted-runners --format json\n", $this->directory, $workspace, $workspace),
            file_get_contents($this->directory . '/calls'),
        );
        $environment = [];
        foreach (explode("\n", trim((string) file_get_contents($this->directory . '/environment'))) as $line) {
            [$name, $value] = explode('=', $line, 2);
            $environment[$name] = $value;
        }
        ksort($environment, SORT_STRING);
        // A shell adds a few variables of its own; none of the caller's reaches the tool.
        $this->assertSame(
            [
                'GH_NO_EXTENSION_UPDATE_NOTIFIER' => '1', 'GH_NO_UPDATE_NOTIFIER' => '1', 'GH_PROMPT_DISABLED' => '1', 'GH_TELEMETRY' => 'false',
                'HOME' => $workspace . '/home', 'NO_COLOR' => '1', 'PATH' => '/usr/bin:/bin',
            ],
            array_diff_key($environment, ['PWD' => true, 'OLDPWD' => true, 'SHLVL' => true, '_' => true]),
        );
        $this->assertSame('{"mediaType":"bundle"}', file_get_contents($this->directory . '/bundle.json'));
        $this->assertSame("{\"mediaType\":\"application/vnd.dev.sigstore.trustedroot+json;version=0.1\"}\n", file_get_contents($this->directory . '/roots'));
    }

    #[Test]
    public function handsABundleOfSeveralLinesToTheToolAsJsonLines(): void
    {
        $this->verify("{\"line\":1}\n{\"line\":2}\n");

        $this->assertSame("{\"line\":1}\n{\"line\":2}\n", file_get_contents($this->directory . '/bundle.jsonl'));
        $this->assertFileDoesNotExist($this->directory . '/bundle.json');
    }

    #[Test]
    public function leavesNoWorkingDirectoryBehind(): void
    {
        foreach ([null, 1] as $status) {
            $this->answer($this->attestation(), $status);
            $this->verify();

            $this->assertDirectoryDoesNotExist(trim((string) file_get_contents($this->directory . '/directory')));
        }
    }

    #[Test]
    public function failsWhenTheToolDoesNotVerifyTheAttestation(): void
    {
        $this->answer('', 1);

        $this->assertSame([ReleaseReason::NotVerified, null], $this->verify());
    }

    /**
     * @param array<string, string|null> $certificate
     * @param array<string, mixed> $statement
     */
    #[Test]
    #[DataProvider('otherSources')]
    public function failsWhenTheVerifiedAttestationNamesAnotherSource(ReleaseReason $reason, array $certificate, array $statement = []): void
    {
        $this->answer($this->attestation($certificate, $statement));

        [$actual, $attested] = $this->verify();

        $this->assertSame($reason, $actual);
        $this->assertIsArray($attested);
    }

    /** @return iterable<string, array{0: ReleaseReason, 1: array<string, string|null>, 2?: array<string, mixed>}> */
    public static function otherSources(): iterable
    {
        $other = str_repeat('1', 40);

        yield 'another predicate type' => [ReleaseReason::PredicateMismatch, [], ['predicateType' => 'https://cyclonedx.org/bom']];
        yield 'other subjects' => [ReleaseReason::SubjectMismatch, [], ['subject' => [['name' => 'kcode.phar', 'digest' => ['sha256' => str_repeat('2', 64)]]]]];
        yield 'a subject without a SHA-256' => [ReleaseReason::SubjectMismatch, [], ['subject' => [['name' => 'kcode.phar', 'digest' => ['sha512' => self::DIGEST]], 'kcode.phar']]];
        yield 'another issuer' => [ReleaseReason::IssuerMismatch, ['issuer' => 'https://gitlab.com']];
        yield 'no issuer' => [ReleaseReason::IssuerMismatch, ['issuer' => null]];
        yield 'another repository' => [ReleaseReason::RepositoryMismatch, ['sourceRepositoryURI' => 'https://github.com/KaririCode-PHP/devkit-fork']];
        yield 'another revision' => [ReleaseReason::RevisionMismatch, ['sourceRepositoryDigest' => $other]];
        yield 'another ref' => [ReleaseReason::RefMismatch, ['sourceRepositoryRef' => 'refs/heads/feature']];
        yield 'another workflow' => [ReleaseReason::WorkflowMismatch, ['subjectAlternativeName' => self::REPOSITORY . '/.github/workflows/other.yml@refs/heads/main']];
        yield 'a workflow of another repository' => [ReleaseReason::WorkflowMismatch, ['subjectAlternativeName' => 'https://github.com/KaririCode-PHP/shared/.github/workflows/ci.yml@refs/heads/main']];
        yield 'a repository whose name only starts alike' => [ReleaseReason::WorkflowMismatch, ['subjectAlternativeName' => self::REPOSITORY . '-fork/.github/workflows/ci.yml@refs/heads/main']];
        yield 'the workflow at another ref' => [ReleaseReason::WorkflowMismatch, ['subjectAlternativeName' => self::REPOSITORY . '/.github/workflows/ci.yml@refs/tags/v1']];
        yield 'the workflow at another revision' => [ReleaseReason::WorkflowMismatch, ['buildSignerDigest' => $other]];
        yield 'no signer' => [ReleaseReason::WorkflowMismatch, ['subjectAlternativeName' => null]];
        yield 'the workflow file in another case' => [ReleaseReason::WorkflowMismatch, ['subjectAlternativeName' => self::REPOSITORY . '/.github/workflows/CI.yml@refs/heads/main']];
        yield 'a self-hosted runner' => [ReleaseReason::RunnerMismatch, ['runnerEnvironment' => 'self-hosted']];
        yield 'no runner environment' => [ReleaseReason::RunnerMismatch, ['runnerEnvironment' => null]];
        yield 'a subject whose digest is text' => [ReleaseReason::SubjectMismatch, [], ['subject' => [['name' => 'kcode.phar', 'digest' => 'sha256:' . self::DIGEST]]]];
        yield 'a subject whose SHA-256 is no text' => [ReleaseReason::SubjectMismatch, [], ['subject' => [['name' => 'kcode.phar', 'digest' => ['sha256' => 7]]]]];
        yield 'no certificate field' => [ReleaseReason::IssuerMismatch, array_fill_keys([
            'certificateIssuer', 'subjectAlternativeName', 'issuer', 'githubWorkflowTrigger', 'buildSignerURI', 'buildSignerDigest', 'runnerEnvironment',
            'sourceRepositoryURI', 'sourceRepositoryDigest', 'sourceRepositoryRef', 'runInvocationURI', 'sourceRepositoryVisibilityAtSigning',
        ], null)];
        // The first expectation that is not met names the mismatch.
        yield 'another predicate type and another issuer' => [ReleaseReason::PredicateMismatch, ['issuer' => 'https://gitlab.com'], ['predicateType' => 'https://cyclonedx.org/bom']];
        yield 'other subjects and another issuer' => [ReleaseReason::SubjectMismatch, ['issuer' => 'https://gitlab.com'], ['subject' => []]];
        yield 'another issuer and another repository' => [ReleaseReason::IssuerMismatch, ['issuer' => 'https://gitlab.com', 'sourceRepositoryURI' => 'https://github.com/KaririCode-PHP/devkit-fork']];
        yield 'another repository and another revision' => [ReleaseReason::RepositoryMismatch, ['sourceRepositoryURI' => 'https://github.com/KaririCode-PHP/devkit-fork', 'sourceRepositoryDigest' => $other]];
        yield 'another revision and another ref' => [ReleaseReason::RevisionMismatch, ['sourceRepositoryDigest' => $other, 'sourceRepositoryRef' => 'refs/heads/feature']];
        yield 'another ref and another workflow' => [ReleaseReason::RefMismatch, ['sourceRepositoryRef' => 'refs/heads/feature', 'subjectAlternativeName' => self::REPOSITORY . '/.github/workflows/other.yml@refs/heads/main']];
        yield 'another workflow and a self-hosted runner' => [ReleaseReason::WorkflowMismatch, ['buildSignerDigest' => $other, 'runnerEnvironment' => 'self-hosted']];
    }

    #[Test]
    public function comparesTheRepositoryNameWithoutRegardToCase(): void
    {
        $this->assertSame(ReleaseReason::Verified, $this->verify(repository: 'kariricode-php/DEVKIT')[0]);

        $signer = 'https://github.com/kariricode-php/DEVKIT/.github/workflows/ci.yml@refs/heads/main';
        $this->answer($this->attestation(['subjectAlternativeName' => $signer, 'sourceRepositoryURI' => 'https://github.com/KARIRICODE-PHP/devkit']));
        $this->assertSame([ReleaseReason::Verified, array_replace(self::ATTESTED, ['signer' => $signer])], $this->verify());
    }

    #[Test]
    public function leavesOutCertificateFieldsThatAreNotTextAndReadsSubjectsByName(): void
    {
        $entry = self::entry([], ['subject' => ['first' => ['name' => 'kcode.phar', 'digest' => ['sha256' => self::DIGEST]]]]);
        $this->answer(json_encode([$entry], JSON_THROW_ON_ERROR));
        $this->assertSame([ReleaseReason::Verified, self::ATTESTED], $this->verify());

        $entry['verificationResult']['signature']['certificate']['issuer'] = 7;
        $this->answer(json_encode([$entry], JSON_THROW_ON_ERROR));
        $this->assertSame([ReleaseReason::IssuerMismatch, self::ATTESTED], $this->verify());
    }

    #[Test]
    public function readsTheMostAttestationsAndSubjectsOneVerificationHolds(): void
    {
        $subjects = [...array_fill(0, 4_095, ['name' => 'other.phar', 'digest' => ['sha256' => str_repeat('3', 64)]]), ['name' => 'kcode.phar', 'digest' => ['sha256' => self::DIGEST]]];
        $other = self::entry(['runnerEnvironment' => 'self-hosted']);
        $this->answer(json_encode([...array_fill(0, 63, $other), self::entry([], ['subject' => $subjects])], JSON_THROW_ON_ERROR));

        $this->assertSame([ReleaseReason::Verified, self::ATTESTED], $this->verify());

        $this->answer(json_encode([self::entry([], ['subject' => [...$subjects, $subjects[0]]])], JSON_THROW_ON_ERROR));
        $this->assertSame([ReleaseReason::UnsupportedOutput, null], $this->verify());
    }

    #[Test]
    public function passesWhenOneOfSeveralVerifiedAttestationsMatchesAndOtherwiseNamesTheFirstMismatch(): void
    {
        $other = self::entry(['sourceRepositoryRef' => 'refs/heads/feature']);
        $third = self::entry(['runnerEnvironment' => 'self-hosted']);
        $this->answer(json_encode([$other, self::entry(), $third], JSON_THROW_ON_ERROR));

        $this->assertSame([ReleaseReason::Verified, self::ATTESTED], $this->verify());

        $this->answer(json_encode([$third, $other], JSON_THROW_ON_ERROR));

        $this->assertSame(ReleaseReason::RunnerMismatch, $this->verify()[0]);
    }

    #[Test]
    public function reportsOnlyCertificateFieldsOfTheExpectedForm(): void
    {
        $this->answer($this->attestation([
            'sourceRepositoryDigest' => "\e[31m" . self::REVISION,
            'sourceRepositoryRef' => "refs/heads/main\nResult: admitted",
            'subjectAlternativeName' => self::SIGNER . ' and more',
            'runInvocationURI' => 'https://example.org/actions/runs/1/attempts/1',
        ]));

        [$reason, $attested] = $this->verify();

        $this->assertSame(ControlStatus::Failed, $reason->status());
        $this->assertSame(['revision' => null, 'ref' => null, 'signer' => null, 'run' => null], $attested);
    }

    #[Test]
    public function repeatsNothingTheToolWrote(): void
    {
        foreach ([[$this->attestation(), null], ['the tool said this on stdout', 1], ['the tool said this on stdout', 0], ['the tool said this on stdout', 4]] as [$output, $status]) {
            $this->answer($output, $status);

            $this->assertStringNotContainsString('the tool said', json_encode($this->verify(), JSON_THROW_ON_ERROR));
        }
    }

    #[Test]
    public function isIncompleteWhenTheTrustRootsCannotBeFetched(): void
    {
        file_put_contents($this->directory . '/roots.status', '1');
        $this->assertSame([ReleaseReason::TrustRootsUnavailable, null], $this->verify());
        $this->assertSame("attestation trusted-root\n", file_get_contents($this->directory . '/calls'));

        unlink($this->directory . '/roots.status');
        touch($this->directory . '/roots.empty');
        $this->assertSame([ReleaseReason::TrustRootsUnavailable, null], $this->verify());
    }

    #[Test]
    public function isIncompleteWhenTheBundleCannotBeHandedToTheTool(): void
    {
        // The stand-in leaves a directory in the working directory where the copy of the bundle goes.
        touch($this->directory . '/bundle.blocked');

        $this->assertSame([ReleaseReason::ToolError, null], $this->verify());
        $this->assertSame("attestation trusted-root\n", file_get_contents($this->directory . '/calls'));
    }

    #[Test]
    public function isIncompleteWhenTheToolIsNotTheOneThatWasPinned(): void
    {
        $refused = [ReleaseReason::ToolNotAdmitted, null];

        $this->assertSame($refused, $this->verify(digest: str_repeat('0', 64)));
        $this->assertSame($refused, $this->verify(tool: $this->directory . '/absent'));
        symlink($this->tool, $this->directory . '/link');
        $this->assertSame($refused, $this->verify(tool: $this->directory . '/link'));
        chmod($this->tool, 0o722);
        $this->assertSame($refused, $this->verify());
        $this->assertFileDoesNotExist($this->directory . '/calls');
    }

    #[Test]
    public function isIncompleteWhenTheToolExceedsItsTimeLimit(): void
    {
        touch($this->directory . '/slow');
        $started = hrtime(true);

        $result = $this->verify(provenance: new ReleaseProvenance(timeoutMs: 300));

        $this->assertSame([ReleaseReason::ToolTimeout, null], $result);
        $this->assertLessThan(4.0, (hrtime(true) - $started) / 1e9);
    }

    #[Test]
    public function isIncompleteWhenTheToolEndsInAnyOtherWay(): void
    {
        $failed = [ReleaseReason::ToolError, null];
        foreach ([2, 4, 127] as $status) {
            $this->answer($this->attestation(), $status);
            $this->assertSame($failed, $this->verify());
        }
        $cancelled = new ReleaseProvenance(new PinnedProviderExecutor(new ExecutableVerifier(), new BoundedExecutor(static fn(): bool => true)));

        $this->assertSame($failed, $this->verify(provenance: $cancelled));
    }

    #[Test]
    #[DataProvider('unreadableOutput')]
    public function isIncompleteWhenTheToolReportsAVerificationItCannotRead(string $output): void
    {
        $this->answer($output);

        $this->assertSame([ReleaseReason::UnsupportedOutput, null], $this->verify());
    }

    /** @return iterable<string, array{string}> */
    public static function unreadableOutput(): iterable
    {
        $entry = self::entry();
        $encode = static fn(mixed $value): string => json_encode($value, JSON_THROW_ON_ERROR);

        yield 'nothing' => [''];
        yield 'text' => ['Loaded digest sha256:5f70 for file://artifact'];
        yield 'no attestation' => ['[]'];
        yield 'an object' => [$encode(['verificationResult' => $entry['verificationResult']])];
        yield 'an entry that is no object' => ['[1]'];
        yield 'no verification result' => [$encode([['attestation' => []]])];
        yield 'no certificate' => [$encode([['verificationResult' => ['signature' => [], 'statement' => $entry['verificationResult']['statement']]]])];
        yield 'no statement' => [$encode([['verificationResult' => ['signature' => $entry['verificationResult']['signature']]]])];
        yield 'no predicate type' => [$encode([['verificationResult' => ['statement' => ['subject' => []]] + $entry['verificationResult']]])];
        yield 'no subject list' => [$encode([['verificationResult' => ['statement' => ['predicateType' => 'https://slsa.dev/provenance/v1', 'subject' => 'kcode.phar']] + $entry['verificationResult']]])];
        yield 'more attestations than one artifact has' => [$encode(array_fill(0, 65, $entry))];
        yield 'nested too deeply' => [str_repeat('[', 65) . str_repeat(']', 65)];
        yield 'a verification result that is a list' => [$encode([['verificationResult' => [1, 2]]])];
        yield 'a signature that is text' => [$encode([['verificationResult' => ['signature' => 'signed'] + $entry['verificationResult']]])];
        yield 'a predicate type that is no text' => [$encode([['verificationResult' => ['statement' => ['predicateType' => 1] + $entry['verificationResult']['statement']] + $entry['verificationResult']]])];
        // Every entry is read before any is compared with the expected source.
        yield 'a matching attestation before one it cannot read' => [$encode([$entry, ['attestation' => []]])];
    }

    /** @return array{ReleaseReason, array<string, string|null>|null} The reason, and what the certificate says */
    private function verify(string $bundle = '{}', ?string $tool = null, ?string $digest = null, string $repository = 'KaririCode-PHP/devkit', ?ReleaseProvenance $provenance = null): array
    {
        @unlink($this->directory . '/calls');
        $verification = ($provenance ?? new ReleaseProvenance())->verify(
            $tool ?? $this->tool,
            Sha256::from($digest ?? $this->digest),
            new ArtifactAttestation($this->directory . '/artifact', Sha256::from(self::DIGEST), $bundle),
            new ExpectedBuild($repository, GitRevision::from(self::REVISION), 'refs/heads/main', '.github/workflows/ci.yml'),
        );
        $attested = $verification->attested;

        return [$verification->reason, $attested instanceof AttestedBuild ? ['revision' => $attested->revision?->digits, 'ref' => $attested->ref, 'signer' => $attested->signer, 'run' => $attested->run] : null];
    }

    /** What the stand-in prints for `attestation verify`, and the status it ends with. */
    private function answer(string $output, ?int $status = null): void
    {
        file_put_contents($this->directory . '/verify.json', $output);
        @unlink($this->directory . '/verify.status');
        if (null !== $status) {
            file_put_contents($this->directory . '/verify.status', (string) $status);
        }
    }

    /**
     * @param array<string, string|null> $certificate Fields that differ from the expected source; null leaves one out
     * @param array<string, mixed> $statement
     */
    private function attestation(array $certificate = [], array $statement = []): string
    {
        return json_encode([self::entry($certificate, $statement)], JSON_THROW_ON_ERROR);
    }

    /**
     * One entry of `gh attestation verify --format json`, with the fields GitHub CLI 2.106.1 writes.
     * @param array<string, string|null> $certificate
     * @param array<string, mixed> $statement
     * @return array{attestation: array<string, mixed>, verificationResult: array{signature: array<string, mixed>, statement: array<string, mixed>}}
     */
    private static function entry(array $certificate = [], array $statement = []): array
    {
        return [
            'attestation' => ['bundle' => ['mediaType' => 'application/vnd.dev.sigstore.bundle.v0.3+json'], 'bundle_url' => '', 'initiator' => ''],
            'verificationResult' => [
                'mediaType' => 'application/vnd.dev.sigstore.verificationresult+json;version=0.1',
                'signature' => ['certificate' => array_filter(array_replace([
                    'certificateIssuer' => 'CN=sigstore-intermediate,O=sigstore.dev',
                    'subjectAlternativeName' => self::SIGNER,
                    'issuer' => 'https://token.actions.githubusercontent.com',
                    'githubWorkflowTrigger' => 'push',
                    'buildSignerURI' => self::SIGNER,
                    'buildSignerDigest' => self::REVISION,
                    'runnerEnvironment' => 'github-hosted',
                    'sourceRepositoryURI' => self::REPOSITORY,
                    'sourceRepositoryDigest' => self::REVISION,
                    'sourceRepositoryRef' => 'refs/heads/main',
                    'runInvocationURI' => self::RUN,
                    'sourceRepositoryVisibilityAtSigning' => 'public',
                ], $certificate), static fn(?string $value): bool => null !== $value)],
                'verifiedTimestamps' => [['type' => 'Tlog', 'uri' => 'https://rekor.sigstore.dev', 'timestamp' => '2026-12-08T12:00:00Z']],
                'statement' => array_replace([
                    '_type' => 'https://in-toto.io/Statement/v1',
                    'subject' => [['name' => 'other.phar', 'digest' => ['sha256' => str_repeat('3', 64)]], ['name' => 'kcode.phar', 'digest' => ['sha256' => self::DIGEST]]],
                    'predicateType' => 'https://slsa.dev/provenance/v1',
                    'predicate' => ['buildDefinition' => ['buildType' => 'https://actions.github.io/buildtypes/workflow/v1']],
                ], $statement),
            ],
        ];
    }
}
