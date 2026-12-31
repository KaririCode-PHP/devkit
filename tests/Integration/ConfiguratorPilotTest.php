<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Integration;

use KaririCode\Devkit\Architecture\AdmissionDecision;
use KaririCode\Devkit\Architecture\AdmissionVerdict;
use KaririCode\Devkit\Architecture\AssessmentPipeline;
use KaririCode\Devkit\Architecture\DeliveredObservation;
use KaririCode\Devkit\Architecture\ObservationContext;
use KaririCode\Devkit\Architecture\ObservationExecution;
use KaririCode\Devkit\Architecture\ObservationSubject;
use KaririCode\Devkit\Architecture\ObservationVerifier;
use KaririCode\Devkit\Architecture\TrustedPolicyLoader;
use KaririCode\Devkit\Architecture\VerifierOutcome;
use KaririCode\Devkit\Core\ProcessExecutor;
use KaririCode\Devkit\Security\Workspace;
use KaririCode\Devkit\ValueObject\GitRevision;
use KaririCode\Devkit\ValueObject\Sha256;
use KaririCode\Devkit\ValueObject\ToolResult;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** The files of the Configurator pilot against the policy loader and the assessment pipeline that read them. */
#[CoversNothing]
final class ConfiguratorPilotTest extends TestCase
{
    private const string PILOT = __DIR__ . '/../experiments/configurator-pilot';
    private const string REQUIREMENT = 'KC-CFG-SEALED-ALIASES-01';
    private const string REVISION = '2332b664bcbbbba85c5d290a7209ca00f81725d5';
    private const string BASELINE = 'd2faf3275c6a1c7b2213aa1fb21c45cda8914f1d';

    private string $directory;

    protected function setUp(): void
    {
        $directory = Workspace::create('kcode-pilot-');
        self::assertNotNull($directory);
        $this->directory = $directory;
        file_put_contents($directory . '/composer.lock', '{}');
        file_put_contents($directory . '/stderr', '');
    }

    protected function tearDown(): void
    {
        if (isset($this->directory)) {
            Workspace::remove($this->directory);
        }
    }

    #[Test]
    public function thePinsMatchTheFiles(): void
    {
        $pins = file(self::PILOT . '/pins.sha256', FILE_IGNORE_NEW_LINES);
        self::assertIsArray($pins);
        self::assertCount(7, $pins);
        foreach ($pins as $pin) {
            [$digest, $name] = explode('  ', $pin);
            self::assertSame($digest, hash_file('sha256', self::PILOT . '/' . $name), $name);
        }
    }

    #[Test]
    public function theCandidateIsAdmittedAndTheBaselineRejected(): void
    {
        self::assertEquals(new AdmissionDecision(AdmissionVerdict::Admitted, rejected: [], incomplete: []), $this->assess($this->receipt('candidate'), 0));
        self::assertEquals(new AdmissionDecision(AdmissionVerdict::Rejected, rejected: [self::REQUIREMENT], incomplete: []), $this->assess($this->receipt('baseline'), 1));
    }

    /** @return iterable<string, array{string, int, string, VerifierOutcome}> */
    public static function inconclusiveRuns(): iterable
    {
        $receipt = (string) file_get_contents(self::PILOT . '/candidate.local.json');
        yield 'timeout' => ['', 124, '', VerifierOutcome::Timeout];
        yield 'crash without a receipt' => ['', 255, '', VerifierOutcome::Error];
        yield 'passing receipt with a failing exit' => [$receipt, 1, '', VerifierOutcome::Error];
        yield 'failing receipt with a passing exit' => [(string) file_get_contents(self::PILOT . '/baseline.local.json'), 0, '', VerifierOutcome::Error];
        yield 'output on stderr' => [$receipt, 0, 'Deprecated: something', VerifierOutcome::Error];
        yield 'two receipts' => [$receipt . $receipt, 0, '', VerifierOutcome::Error];
        yield 'a check left out' => [(string) preg_replace('/,\s+"output.date.detached": true/', '', $receipt), 0, '', VerifierOutcome::Error];
        yield 'passed against its own checks' => [(string) preg_replace('/detached": true/', 'detached": false', $receipt, 1), 0, '', VerifierOutcome::Error];
        yield 'too large' => [str_pad($receipt, 4097), 0, '', VerifierOutcome::Error];
        yield 'not an object' => ['[]', 0, '', VerifierOutcome::Error];
    }

    #[DataProvider('inconclusiveRuns')]
    #[Group('fail-closed')]
    #[Test]
    public function aRunThatDidNotCompleteIsNeitherAnApprovalNorACounterexample(string $receipt, int $code, string $stderr, VerifierOutcome $outcome): void
    {
        file_put_contents($this->directory . '/stderr', $stderr);

        self::assertEquals(new AdmissionDecision(AdmissionVerdict::Inconclusive, rejected: [], incomplete: [self::REQUIREMENT]), $this->assess($receipt, $code, $outcome));
    }

    #[Test]
    public function theSignedCandidateIsAdmittedAndTheSignedBaselineRejected(): void
    {
        self::assertSame([0, 'admitted', 0], $this->admit('candidate'));
        self::assertSame([1, 'rejected', 0], $this->admit('baseline'));
    }

    /** @return iterable<string, array{array<string, string>}> */
    public static function untrustedInputs(): iterable
    {
        yield 'policy that was not approved' => [['policy-sha256' => str_repeat('0', 64)]];
        yield 'signature of another commit' => [['signer-revision' => str_repeat('0', 40)]];
        yield 'signature on another ref' => [['signer-ref' => 'refs/heads/other']];
        yield 'another run' => [['run' => 'run-2']];
        yield 'another image' => [['image-sha256' => str_repeat('0', 64)]];
        yield 'verifier that is not the pinned one' => [['gh-sha256' => str_repeat('0', 64)]];
        yield 'receipt of the baseline' => [['receipt' => self::PILOT . '/baseline.local.json']];
        yield 'another pinned revision' => [['revision' => self::BASELINE]];
    }

    /** @param array<string, string> $changed */
    #[DataProvider('untrustedInputs')]
    #[Group('fail-closed')]
    #[Test]
    public function aSignedObservationIsHeldBackWhenItsContextIsNotTheTrustedOne(array $changed): void
    {
        self::assertSame([2, 'inconclusive', 1], $this->admit('candidate', $changed));
    }

    #[Group('fail-closed')]
    #[Test]
    public function changedBytesAreHeldBack(): void
    {
        $options = $this->signed('candidate');
        file_put_contents($options['observation'], "\n", FILE_APPEND);

        self::assertSame([2, 'inconclusive', 1], $this->report($options));
    }

    #[Group('fail-closed')]
    #[Test]
    public function aMissingFileOrOptionOrAnUnknownRevisionIsRefused(): void
    {
        foreach (['observation' => '/missing', 'receipt' => '/missing', 'bundle' => '/missing', 'revision' => str_repeat('a', 40), 'run' => ''] as $name => $value) {
            $result = $this->start([PHP_BINARY, self::PILOT . '/admit.php', ...$this->flags([...$this->signed('candidate'), $name => $value])]);
            self::assertSame(2, $result->exitCode, $name);
            self::assertSame('', $result->stdout, $name);
        }
    }

    #[Group('fail-closed')]
    #[Test]
    public function anOptionThatIsNoDigestOrRevisionIsRefused(): void
    {
        foreach (['image-sha256', 'gh-sha256', 'policy-sha256', 'signer-revision'] as $name) {
            $result = $this->start([PHP_BINARY, self::PILOT . '/admit.php', ...$this->flags([...$this->signed('candidate'), $name => 'latest'])]);
            self::assertSame(2, $result->exitCode, $name);
            self::assertSame('', $result->stdout, $name);
        }
    }

    /**
     * @param array<string, string> $changed
     * @return array{int, string, int} The exit code, the verdict and the invalid evidence
     */
    private function admit(string $role, array $changed = []): array
    {
        return $this->report([...$this->signed($role), ...$changed]);
    }

    /**
     * @param array<string, string> $options
     * @return array{int, string, int}
     */
    private function report(array $options): array
    {
        $result = $this->start([PHP_BINARY, self::PILOT . '/admit.php', ...$this->flags($options)]);
        $report = json_decode($result->stdout, true, 8, JSON_THROW_ON_ERROR);
        self::assertIsArray($report);

        return [$result->exitCode, $report['verdict'], $report['invalidEvidence']];
    }

    /**
     * @param array<string, string> $options
     * @return list<string>
     */
    private function flags(array $options): array
    {
        return array_map(static fn(string $name, string $value): string => "--{$name}={$value}", array_keys($options), $options);
    }

    /**
     * The options for an observation of the local receipt, with a stand-in for the GitHub CLI that reports a
     * signature of the pilot workflow for exactly these bytes.
     * @return array<string, string>
     */
    private function signed(string $role): array
    {
        $revision = 'candidate' === $role ? self::REVISION : self::BASELINE;
        $locks = (string) file_get_contents(self::PILOT . '/' . $revision . '.locks.sha256');
        $image = hash('sha256', 'image');
        $built = $this->start([
            'bash', self::PILOT . '/build-observation.sh', self::PILOT . '/' . $role . '.local.json', $this->directory . '/stderr',
            'candidate' === $role ? '0' : '1', $revision, $this->directory . '/composer.lock', $image, 'run-1',
        ]);
        self::assertSame(0, $built->exitCode, $built->stderr);
        // The lock file of the Configurator is not here; the observation names its pinned digest.
        $bytes = str_replace(hash('sha256', '{}'), substr($locks, 0, 64), $built->stdout);
        file_put_contents($this->directory . '/observation.json', $bytes);
        file_put_contents($this->directory . '/bundle.json', $this->verification(hash('sha256', $bytes)));
        file_put_contents($this->directory . '/gh', <<<'SH'
            #!/bin/sh
            case "$1 $2" in
              'attestation trusted-root') echo '{"mediaType":"fixture"}' ;;
              'attestation verify') cat "$7" ;;
              *) exit 1 ;;
            esac
            SH);
        chmod($this->directory . '/gh', 0o700);

        return [
            'observation' => $this->directory . '/observation.json',
            'receipt' => self::PILOT . '/' . $role . '.local.json',
            'bundle' => $this->directory . '/bundle.json',
            'revision' => $revision,
            'image-sha256' => $image,
            'run' => 'run-1',
            'gh' => $this->directory . '/gh',
            'gh-sha256' => (string) hash_file('sha256', $this->directory . '/gh'),
            'policy-sha256' => (string) hash_file('sha256', self::PILOT . '/policy-proposal.json'),
            'signer-revision' => str_repeat('b', 40),
            'signer-ref' => 'refs/heads/main',
        ];
    }

    private function verification(string $digest): string
    {
        $repository = 'https://github.com/KaririCode-PHP/devkit';

        return json_encode([['verificationResult' => [
            'signature' => ['certificate' => [
                'issuer' => 'https://token.actions.githubusercontent.com',
                'sourceRepositoryURI' => $repository,
                'sourceRepositoryDigest' => str_repeat('b', 40),
                'sourceRepositoryRef' => 'refs/heads/main',
                'subjectAlternativeName' => $repository . '/.github/workflows/configurator-pilot.yml@refs/heads/main',
                'buildSignerDigest' => str_repeat('b', 40),
                'runnerEnvironment' => 'github-hosted',
            ]],
            'statement' => [
                'predicateType' => 'https://slsa.dev/provenance/v1',
                'subject' => [['digest' => ['sha256' => $digest]]],
            ],
        ]]], JSON_THROW_ON_ERROR);
    }

    /** @param list<string> $command */
    private function start(array $command): ToolResult
    {
        return new ProcessExecutor($this->directory)->execute(toolName: 'pilot', command: $command, inContainer: false);
    }

    private function assess(string $receipt, int $code, VerifierOutcome $outcome = VerifierOutcome::Completed): AdmissionDecision
    {
        $policyBytes = (string) file_get_contents(self::PILOT . '/policy-proposal.json');
        $catalogBytes = (string) file_get_contents(self::PILOT . '/component-catalog.json');
        $policy = new TrustedPolicyLoader()->loadPlan(bytes: $policyBytes, trustedDigest: Sha256::of($policyBytes), catalogBytes: $catalogBytes);
        self::assertNotNull($policy);
        $verifier = $policy->requirementVerifiers[self::REQUIREMENT];
        $environment = Sha256::of('image');
        $path = $this->directory . '/receipt.json';
        file_put_contents($path, $receipt);
        $result = $this->start(['bash', self::PILOT . '/build-observation.sh', $path, $this->directory . '/stderr', (string) $code, self::REVISION, $this->directory . '/composer.lock', $environment->digits, 'run-1']);
        self::assertSame(0, $result->exitCode, $result->stderr);

        $expected = new ObservationContext(
            self::REQUIREMENT,
            new ObservationSubject('KaririCode-PHP/configurator', GitRevision::from(self::REVISION), $policy->catalogSha256, Sha256::of('{}')),
            new ObservationVerifier($verifier, $policy->verifiers[$verifier]),
            new ObservationExecution('run-1', $outcome, $environment),
        );

        return new AssessmentPipeline()->evaluate($policy->required, [
            new DeliveredObservation($result->stdout, Sha256::of($result->stdout), $expected, ['receipt.json' => $receipt]),
        ]);
    }

    private function receipt(string $role): string
    {
        return (string) file_get_contents(self::PILOT . '/' . $role . '.local.json');
    }
}
