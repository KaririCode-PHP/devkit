<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Integration;

use KaririCode\Devkit\Architecture\AssessmentPipeline;
use KaririCode\Devkit\Architecture\TrustedPolicyLoader;
use KaririCode\Devkit\Core\ProcessExecutor;
use KaririCode\Devkit\Security\Workspace;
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
        self::assertCount(6, $pins);
        foreach ($pins as $pin) {
            [$digest, $name] = explode('  ', $pin);
            self::assertSame($digest, hash_file('sha256', self::PILOT . '/' . $name), $name);
        }
    }

    #[Test]
    public function theCandidateIsAdmittedAndTheBaselineRejected(): void
    {
        self::assertSame(
            ['verdict' => 'admitted', 'rejected' => [], 'incomplete' => [], 'invalidEvidence' => 0],
            $this->assess($this->receipt('candidate'), 0),
        );
        self::assertSame(
            ['verdict' => 'rejected', 'rejected' => [self::REQUIREMENT], 'incomplete' => [], 'invalidEvidence' => 0],
            $this->assess($this->receipt('baseline'), 1),
        );
    }

    /** @return iterable<string, array{string, int, string, string}> */
    public static function inconclusiveRuns(): iterable
    {
        $receipt = (string) file_get_contents(self::PILOT . '/candidate.local.json');
        yield 'timeout' => ['', 124, '', 'timeout'];
        yield 'crash without a receipt' => ['', 255, '', 'error'];
        yield 'passing receipt with a failing exit' => [$receipt, 1, '', 'error'];
        yield 'failing receipt with a passing exit' => [(string) file_get_contents(self::PILOT . '/baseline.local.json'), 0, '', 'error'];
        yield 'output on stderr' => [$receipt, 0, 'Deprecated: something', 'error'];
        yield 'two receipts' => [$receipt . $receipt, 0, '', 'error'];
        yield 'a check left out' => [(string) preg_replace('/,\s+"output.date.detached": true/', '', $receipt), 0, '', 'error'];
        yield 'passed against its own checks' => [(string) preg_replace('/detached": true/', 'detached": false', $receipt, 1), 0, '', 'error'];
        yield 'too large' => [str_pad($receipt, 4097), 0, '', 'error'];
        yield 'not an object' => ['[]', 0, '', 'error'];
    }

    #[DataProvider('inconclusiveRuns')]
    #[Group('fail-closed')]
    #[Test]
    public function aRunThatDidNotCompleteIsNeitherAnApprovalNorACounterexample(string $receipt, int $code, string $stderr, string $outcome): void
    {
        file_put_contents($this->directory . '/stderr', $stderr);

        self::assertSame(
            ['verdict' => 'inconclusive', 'rejected' => [], 'incomplete' => [self::REQUIREMENT], 'invalidEvidence' => 0],
            $this->assess($receipt, $code, $outcome),
        );
    }

    /** @return array{verdict: string, rejected: list<string>, incomplete: list<string>, invalidEvidence: int} */
    private function assess(string $receipt, int $code, string $outcome = 'completed'): array
    {
        $policyBytes = (string) file_get_contents(self::PILOT . '/policy-proposal.json');
        $catalogBytes = (string) file_get_contents(self::PILOT . '/component-catalog.json');
        $policy = new TrustedPolicyLoader()->loadPlan(bytes: $policyBytes, trustedDigest: hash('sha256', $policyBytes), catalogBytes: $catalogBytes);
        self::assertNotNull($policy);
        $verifier = $policy['requirementVerifiers'][self::REQUIREMENT];
        $environment = hash('sha256', 'image');
        $path = $this->directory . '/receipt.json';
        file_put_contents($path, $receipt);
        $result = new ProcessExecutor($this->directory)->execute(
            toolName: 'bash',
            command: ['bash', self::PILOT . '/build-observation.sh', $path, $this->directory . '/stderr', (string) $code, self::REVISION, $this->directory . '/composer.lock', $environment, 'run-1'],
            inContainer: false,
        );
        self::assertSame(0, $result->exitCode, $result->stderr);

        return new AssessmentPipeline()->evaluate($policy['required'], [[
            'bytes' => $result->stdout,
            'expected' => [
                'requirementId' => self::REQUIREMENT,
                'subject' => [
                    'repository' => 'KaririCode-PHP/configurator',
                    'revision' => self::REVISION,
                    'catalogSha256' => $policy['catalogSha256'],
                    'lockSha256' => hash('sha256', '{}'),
                ],
                'verifier' => ['id' => $verifier, 'sha256' => $policy['verifiers'][$verifier]],
                'execution' => ['runId' => 'run-1', 'outcome' => $outcome, 'environmentSha256' => $environment],
            ],
            'artifacts' => ['receipt.json' => $receipt],
            'trustedDigest' => hash('sha256', $result->stdout),
        ]]);
    }

    private function receipt(string $role): string
    {
        return (string) file_get_contents(self::PILOT . '/' . $role . '.local.json');
    }
}
