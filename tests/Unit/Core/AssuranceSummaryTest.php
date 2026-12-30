<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use FilesystemIterator;
use InvalidArgumentException;
use KaririCode\Devkit\Core\AssuranceControl;
use KaririCode\Devkit\Core\AssuranceDecision;
use KaririCode\Devkit\Core\AssuranceExecution;
use KaririCode\Devkit\Core\AssurancePlan;
use KaririCode\Devkit\Core\AssuranceProfile;
use KaririCode\Devkit\Core\AssuranceRun;
use KaririCode\Devkit\Core\AssuranceRunReader;
use KaririCode\Devkit\Core\AssuranceRunRecord;
use KaririCode\Devkit\Core\AssuranceStatus;
use KaririCode\Devkit\Core\AssuranceSummary;
use KaririCode\Devkit\Core\AssuranceTools;
use KaririCode\Devkit\Core\ControlReason;
use KaririCode\Devkit\Core\ControlResult;
use KaririCode\Devkit\Core\DecisionReason;
use KaririCode\Devkit\Core\DecisionReasonKind;
use KaririCode\Devkit\Core\DocumentationKnowledgeExport;
use KaririCode\Devkit\Core\OwnerDocuments;
use KaririCode\Devkit\Core\ProcessExecutor;
use KaririCode\Devkit\Core\RecordedReport;
use KaririCode\Devkit\Core\ReportFile;
use KaririCode\Devkit\Core\SummaryRefusal;
use KaririCode\Devkit\Documentation\KnowledgeExportRecord;
use KaririCode\Devkit\Security\EvidenceContext;
use KaririCode\Devkit\Security\PackageVersion;
use KaririCode\Devkit\Security\ProviderScanReport;
use KaririCode\Devkit\Security\ReportOrigin;
use KaririCode\Devkit\Security\RunId;
use KaririCode\Devkit\Security\ScannedSource;
use KaririCode\Devkit\Security\ScanStatus;
use KaririCode\Devkit\Security\SecurityConfiguration;
use KaririCode\Devkit\Security\SecurityEvidence;
use KaririCode\Devkit\Security\SecurityFindingReader;
use KaririCode\Devkit\Security\SecurityPolicy;
use KaririCode\Devkit\Security\SecurityPolicyReader;
use KaririCode\Devkit\Tests\Unit\Support\Versions;
use KaririCode\Devkit\ValueObject\GitRevision;
use KaririCode\Devkit\ValueObject\Sha256;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

#[CoversClass(AssuranceDecision::class)]
#[CoversClass(AssuranceRun::class)]
#[CoversClass(AssuranceRunReader::class)]
#[CoversClass(AssuranceRunRecord::class)]
#[CoversClass(AssuranceSummary::class)]
#[CoversClass(AssuranceTools::class)]
#[CoversClass(ControlResult::class)]
#[CoversClass(DecisionReason::class)]
#[CoversClass(OwnerDocuments::class)]
#[CoversClass(RecordedReport::class)]
#[CoversClass(SummaryRefusal::class)]
final class AssuranceSummaryTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/kcode_assurance_' . bin2hex(random_bytes(6));
        mkdir($this->directory . '/project/src', 0o700, true);
    }

    protected function tearDown(): void
    {
        $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->directory, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($items as $item) {
            /** @var SplFileInfo $item */
            $item->isDir() && ! $item->isLink() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($this->directory);
    }

    private function source(): ScannedSource
    {
        return new ScannedSource(GitRevision::from(str_repeat('a', 40)), Sha256::from(str_repeat('b', 64)), dirty: false);
    }

    private function tools(AssuranceExecution $execution = AssuranceExecution::Host, ?Sha256 $lock = null): AssuranceTools
    {
        return new AssuranceTools('1.3.1', '8.4.21', $execution, $lock, [new PackageVersion('phpstan/phpstan', '2.4.0')]);
    }

    /** @param array<string, mixed> $changes What the project changes in the fast profile */
    private function plan(array $changes = []): AssurancePlan
    {
        return AssurancePlan::resolve(['profiles' => ['fast' => $changes]], AssuranceProfile::Fast);
    }

    /** @param list<RecordedReport> $evidence */
    private function recorded(string $id, string $status = 'passed', array $evidence = []): ControlResult
    {
        $reason = match (AssuranceStatus::from($status)) {
            AssuranceStatus::Passed => ControlReason::Completed,
            AssuranceStatus::Failed => ControlReason::Findings,
            AssuranceStatus::Unavailable => ControlReason::ToolNotInstalled,
            AssuranceStatus::Error => ControlReason::UnexpectedExitStatus,
        };

        return new ControlResult(AssuranceControl::from($id), $reason, ['passed' => 0, 'failed' => 1, 'error' => 2][$status] ?? null, 12, $evidence);
    }

    private function file(string $name, string $bytes): RecordedReport
    {
        file_put_contents($this->directory . '/' . $name, $bytes);

        return new RecordedReport(ReportFile::from($name), Sha256::of($bytes), \strlen($bytes));
    }

    /**
     * Writes the summary of a run and returns its digest.
     * @param list<ControlResult> $results
     */
    private function summary(AssurancePlan $plan, array $results, ?ScannedSource $source = null): string
    {
        $bytes = AssuranceSummary::create(new AssuranceRun('example/library', $source ?? $this->source(), $plan, $results, $this->tools()));
        file_put_contents($this->directory . '/' . AssuranceSummary::FILE, $bytes);

        return hash('sha256', $bytes);
    }

    /**
     * Rewrites the summary in its canonical form after a change and returns the new digest.
     * @param callable(array<string, mixed>): array<string, mixed> $change
     */
    private function rewrite(callable $change): string
    {
        /** @var array<string, mixed> $document */
        $document = json_decode((string) file_get_contents($this->directory . '/' . AssuranceSummary::FILE), true, 16, JSON_THROW_ON_ERROR);
        $bytes = json_encode($change($document), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n";
        file_put_contents($this->directory . '/' . AssuranceSummary::FILE, $bytes);

        return hash('sha256', $bytes);
    }

    private function verify(string $digest, ?ScannedSource $source = null, ?OwnerDocuments $documents = null): AssuranceDecision|SummaryRefusal
    {
        return AssuranceSummary::verify($this->directory, Sha256::from($digest), $source ?? $this->source(), $documents);
    }

    /** @return array<string, mixed> The decision a summary that verifies repeats, as it records it */
    private function decision(string $digest): array
    {
        $verification = $this->verify($digest);
        $this->assertInstanceOf(AssuranceDecision::class, $verification);

        return AssuranceRunRecord::decision($verification);
    }

    /** What the summary is refused with; `verified` when it is not. */
    private function reason(AssuranceDecision|SummaryRefusal $verification): string
    {
        return $verification instanceof SummaryRefusal ? $verification->value : 'verified';
    }

    private function configuration(): SecurityConfiguration
    {
        $entry = ['id' => 'audit', 'version' => '1.0', 'sha256' => str_repeat('a', 64), 'path' => '/opt/audit', 'timeout_ms' => 1000, 'output_bytes' => 1024];

        return SecurityConfiguration::fromJson(json_encode(['schema_version' => '1.0', 'required' => ['audit'], 'providers' => [$entry]], JSON_THROW_ON_ERROR));
    }

    private function policy(string $threshold = 'high'): SecurityPolicy
    {
        return SecurityPolicyReader::read(['schema_version' => '1.0', 'minimum_blocking_severity' => $threshold]);
    }

    private function documents(string $threshold = 'high'): OwnerDocuments
    {
        return new OwnerDocuments($this->configuration(), $this->policy($threshold));
    }

    /** Scan evidence of the context of this test: a complete scan without findings, one blocking finding, or a provider that did not run. */
    private function scan(string $outcome = 'passed', ?GitRevision $revision = null): string
    {
        $source = new ScannedSource($revision ?? $this->source()->revision, $this->source()->sha256, dirty: false);
        $evidence = new EvidenceContext($this->configuration(), $this->policy(), $source, RunId::random());
        $scope = SecurityEvidence::scope($evidence);
        $finding = SecurityFindingReader::read([
            'schema_version' => '1.0', 'provider' => 'audit', 'provider_version' => '1.0', 'provider_sha256' => str_repeat('a', 64), 'rule' => 'rule',
            'category' => 'sast', 'subject_kind' => 'source', 'subject' => 'src/File.php', 'line' => 1, 'occurrence' => 'case-1', 'severity' => 'critical',
            'confidence' => 'low', 'cwe' => null, 'cve' => null, 'cvss_tenths' => null, 'cvss_vector' => null,
        ]);
        $report = new ProviderScanReport(new ReportOrigin('audit', Versions::of('1.0'), Sha256::from(str_repeat('a', 64)), $scope), 'incomplete' === $outcome ? ScanStatus::Unavailable : ScanStatus::Complete, 'failed' === $outcome ? [$finding] : []);

        return SecurityEvidence::create($evidence, [$report]);
    }

    /** The knowledge export of a small project, as `kcode docs:export` prints it; with provenance, as `--provenance` binds it to a commit. */
    private function knowledge(bool $passing = true, bool $provenance = false): string
    {
        $root = $this->directory . '/project';
        file_put_contents($root . '/composer.json', '{"name": "example/library", "require": {"php": "^8.4"}, "autoload": {"psr-4": {"Example\\\\": "src/"}}}');
        file_put_contents($root . '/README.md', $passing ? "# Example\n" : "# Example\n[Broken](missing.md)\n");
        file_put_contents($root . '/LICENSE', 'MIT');
        file_put_contents($root . '/src/Service.php', '<?php /** Service. */ class Service {}');

        return json_encode(KnowledgeExportRecord::fields(new DocumentationKnowledgeExport()->build($root, $provenance)), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
    }

    #[Test]
    public function theDecisionFollowsFromTheStatusOfEveryControl(): void
    {
        $controls = $this->plan(['security-scan' => ['required' => false], 'tests' => true])->controls;
        $decide = fn(string ...$statuses): array => AssuranceRunRecord::decision(AssuranceDecision::of($controls, array_map(
            fn(string $id, string $status): ControlResult => $this->recorded($id, $status),
            \array_slice(['style', 'static-analysis', 'tests', 'security-scan'], 0, \count($statuses)),
            $statuses,
        )));

        $this->assertSame(['outcome' => 'passed', 'reasons' => []], $decide('passed', 'passed', 'passed', 'passed'));
        // An optional control may be unavailable; a required one may not.
        $this->assertSame(['outcome' => 'passed', 'reasons' => []], $decide('passed', 'passed', 'passed', 'unavailable'));
        $this->assertSame(['outcome' => 'incomplete', 'reasons' => ['required_control_unavailable:tests']], $decide('passed', 'passed', 'unavailable', 'passed'));
        $this->assertSame(['outcome' => 'failed', 'reasons' => ['control_failed:style', 'control_failed:tests']], $decide('failed', 'passed', 'failed', 'unavailable'));
        // An optional control that ran counts like any other.
        $this->assertSame(['outcome' => 'failed', 'reasons' => ['control_failed:security-scan']], $decide('passed', 'passed', 'passed', 'failed'));
        $this->assertSame(['outcome' => 'incomplete', 'reasons' => ['control_error:security-scan']], $decide('passed', 'passed', 'passed', 'error'));
        $this->assertSame(['outcome' => 'incomplete', 'reasons' => ['control_failed:style', 'control_error:static-analysis']], $decide('failed', 'error', 'passed', 'passed'));
        // A control without a result was not run.
        $this->assertSame(['outcome' => 'incomplete', 'reasons' => ['control_not_run:tests', 'control_not_run:security-scan']], $decide('passed', 'passed'));
    }

    #[Test]
    public function theSummaryRecordsTheSourceThePolicyTheResultsAndTheDecision(): void
    {
        $plan = $this->plan(['secrets' => false, 'style' => false, 'tests' => ['required' => false, 'arguments' => ['--suite=Unit']], 'architecture' => true]);
        $architecture = $this->recorded('architecture', evidence: [new RecordedReport(ReportFile::Architecture, Sha256::from(str_repeat('e', 64)), 7)]);
        $results = [$this->recorded('static-analysis'), $this->recorded('tests', 'failed'), $architecture];
        $run = new AssuranceRun('example/library', $this->source(), $plan, $results, $this->tools(AssuranceExecution::Docker, Sha256::from(str_repeat('d', 64))));
        $bytes = AssuranceSummary::create($run);

        $this->assertSame($bytes, AssuranceSummary::create($run));
        $this->assertStringEndsWith("}\n", $bytes);
        $this->assertSame([
            'schema_version' => '1.0',
            'project' => ['name' => 'example/library'],
            'context' => ['revision' => str_repeat('a', 40), 'source_sha256' => str_repeat('b', 64), 'dirty' => false],
            'profile' => 'fast',
            'policy' => [
                'controls' => [
                    ['id' => 'static-analysis', 'category' => 'quality', 'command' => ['analyse'], 'required' => true, 'origin' => 'profile'],
                    ['id' => 'tests', 'category' => 'quality', 'command' => ['test', '--suite=Unit'], 'required' => false, 'origin' => 'project'],
                    ['id' => 'architecture', 'category' => 'architecture', 'command' => ['docs:architecture'], 'required' => true, 'origin' => 'project'],
                ],
                'disabled' => ['style'],
            ],
            'results' => [
                ['id' => 'static-analysis', 'status' => 'passed', 'reason' => 'completed', 'exit_code' => 0, 'duration_ms' => 12, 'evidence' => []],
                ['id' => 'tests', 'status' => 'failed', 'reason' => 'findings', 'exit_code' => 1, 'duration_ms' => 12, 'evidence' => []],
                ['id' => 'architecture', 'status' => 'passed', 'reason' => 'completed', 'exit_code' => 0, 'duration_ms' => 12, 'evidence' => [['file' => 'architecture.json', 'sha256' => str_repeat('e', 64), 'bytes' => 7]]],
            ],
            'tools' => ['kcode' => '1.3.1', 'php' => '8.4.21', 'execution' => 'docker', 'toolchain_lock_sha256' => str_repeat('d', 64), 'packages' => [['name' => 'phpstan/phpstan', 'version' => '2.4.0']]],
            'decision' => ['outcome' => 'failed', 'reasons' => ['control_failed:tests']],
            'limitations' => [
                'The revision, the source digest and the state are declared by the caller; this run does not establish them.',
                'A control is judged by the exit status of its command. A tool that returns one status for findings and for its own failure is recorded as failed.',
                'Digests are consistency checks, not signatures. Carry the digest of this file apart from it.',
            ],
        ], json_decode($bytes, true, 16, JSON_THROW_ON_ERROR));

        $anonymous = AssuranceSummary::create(new AssuranceRun(null, $this->source(), $plan, $results, $this->tools()));
        $this->assertNull(json_decode($anonymous, true, 16, JSON_THROW_ON_ERROR)['project']['name']);
    }

    #[Test]
    public function theRunASummaryDescribesIsReadBackAsItWas(): void
    {
        $plan = $this->plan(['style' => false, 'architecture' => ['required' => false, 'arguments' => ['--x']], 'mutation' => true]);
        $results = [$this->recorded('static-analysis', 'error'), $this->recorded('mutation', 'unavailable'), $this->recorded('architecture', evidence: [new RecordedReport(ReportFile::Architecture, Sha256::from(str_repeat('e', 64)), 0)])];
        $run = new AssuranceRun(null, new ScannedSource(GitRevision::from(str_repeat('1', 64)), Sha256::from(str_repeat('2', 64)), dirty: true), $plan, $results, $this->tools(AssuranceExecution::Docker, Sha256::from(str_repeat('d', 64))));

        $this->assertEquals($run, AssuranceRunReader::read(AssuranceRunRecord::fields($run), $run->source));
    }

    #[Test]
    public function aSummaryLargerThanAConsumerReadsIsNotWritten(): void
    {
        $arguments = array_fill(0, 32, str_repeat('é', 1024));
        $plan = $this->plan(array_fill_keys(['style', 'static-analysis', 'tests', 'mutation', 'complexity', 'architecture', 'documentation', 'dependencies', 'secrets', 'security-scan'], ['arguments' => $arguments]));

        $this->expectException(InvalidArgumentException::class);
        AssuranceSummary::create(new AssuranceRun('example/library', $this->source(), $plan, [], $this->tools()));
    }

    #[Test]
    public function aSummaryVerifiesAgainstItsDigestAndItsSourceAndRepeatsItsDecision(): void
    {
        $digest = $this->summary($this->plan(), [$this->recorded('style'), $this->recorded('static-analysis')]);
        $this->assertEquals(new AssuranceDecision([]), $this->verify($digest));
        $this->assertSame(['outcome' => 'passed', 'reasons' => []], $this->decision($digest));

        // Verification is not approval: a failed and an incomplete decision verify as what they are.
        $digest = $this->summary($this->plan(), [$this->recorded('style', 'failed'), $this->recorded('static-analysis')]);
        $this->assertEquals(new AssuranceDecision([new DecisionReason(DecisionReasonKind::ControlFailed, AssuranceControl::Style)]), $this->verify($digest));
        $this->assertSame(['outcome' => 'failed', 'reasons' => ['control_failed:style']], $this->decision($digest));
        $digest = $this->summary($this->plan(), [$this->recorded('style', 'unavailable'), $this->recorded('static-analysis', 'error')]);
        $this->assertSame(['outcome' => 'incomplete', 'reasons' => ['required_control_unavailable:style', 'control_error:static-analysis']], $this->decision($digest));

        // What describes the run is part of the summary: a control the project removed, the lock of the toolchain.
        $bytes = AssuranceSummary::create(new AssuranceRun(null, $this->source(), $this->plan(['style' => false]), [$this->recorded('static-analysis')], $this->tools(AssuranceExecution::Docker, Sha256::from(str_repeat('d', 64)))));
        file_put_contents($this->directory . '/' . AssuranceSummary::FILE, $bytes);
        $this->assertInstanceOf(AssuranceDecision::class, $this->verify(hash('sha256', $bytes)));
    }

    #[Test]
    public function aMissingSummaryAnotherDigestAndAnotherSourceAreRefused(): void
    {
        $this->assertSame(SummaryRefusal::SummaryMissing, $this->verify(str_repeat('0', 64)));

        $digest = $this->summary($this->plan(), [$this->recorded('style'), $this->recorded('static-analysis')]);
        $this->assertSame(SummaryRefusal::SummaryDigestMismatch, $this->verify(str_repeat('0', 64)));
        $source = $this->source();
        foreach ([
            'revision' => new ScannedSource(GitRevision::from(str_repeat('f', 40)), $source->sha256, $source->dirty),
            'digest' => new ScannedSource($source->revision, Sha256::from(str_repeat('f', 64)), $source->dirty),
            'state' => new ScannedSource($source->revision, $source->sha256, dirty: true),
        ] as $field => $other) {
            $this->assertSame(SummaryRefusal::ContextMismatch, $this->verify($digest, $other), $field);
        }

        file_put_contents($this->directory . '/' . AssuranceSummary::FILE, str_repeat(' ', 1_048_577));
        $this->assertSame(SummaryRefusal::SummaryMissing, $this->verify(hash('sha256', str_repeat(' ', 1_048_577))));
    }

    #[Test]
    public function everyRefusalIsExplained(): void
    {
        $explanations = [];
        foreach (SummaryRefusal::cases() as $refusal) {
            $explanations[$refusal->value] = $refusal->explanation();
        }

        $this->assertSame([
            'summary-missing' => 'The directory holds no assurance.json of at most 1 MiB.',
            'summary-digest-mismatch' => 'assurance.json is not the file --sha256 names. Pass the digest the run printed, carried apart from the file.',
            'summary-not-admitted' => 'assurance.json is not a summary this DevKit release writes.',
            'context-mismatch' => 'The summary was produced for another revision, source digest or state than the one given.',
            'decision-inconsistent' => 'The decision the summary records does not follow from the results it records.',
            'evidence-missing' => 'A report the summary names is not in the directory.',
            'evidence-digest-mismatch' => 'A report in the directory is not the file the summary names.',
            'owner-documents-not-admitted' => 'The summary names scan evidence, which is verified with the owner configuration and policy: pass the four --security options.',
            'evidence-context-mismatch' => 'A report was produced for another source than the summary.',
            'evidence-not-verified' => 'A report does not verify: it is not the unmodified output of its command, or it was produced under other owner documents.',
            'evidence-inconsistent' => 'A report says something else than the result the summary records for its control.',
        ], $explanations);
    }

    /** @return iterable<string, array{callable(array<string, mixed>): array<string, mixed>}> */
    public static function documentsThatAreNotSummaries(): iterable
    {
        $set = static fn(array $path, mixed $value): callable => static function (array $document) use ($path, $value): array {
            $target = &$document;
            foreach ($path as $key) {
                $target = &$target[$key];
            }
            $target = $value;

            return $document;
        };
        yield 'another schema version' => [$set(['schema_version'], '2.0')];
        yield 'a project that is not one' => [$set(['project'], 'example/library')];
        yield 'a project name that is not a string' => [$set(['project', 'name'], 1)];
        yield 'a profile that does not exist' => [$set(['profile'], 'strict')];
        yield 'a removed control that does not exist' => [$set(['policy', 'disabled'], ['security:dast'])];
        yield 'a removed control that is selected' => [$set(['policy', 'disabled'], ['style'])];
        yield 'a control removed twice' => [$set(['policy', 'disabled'], ['tests', 'tests'])];
        yield 'removed controls that are not names' => [$set(['policy', 'disabled'], [1])];
        yield 'tools that are not described' => [$set(['tools'], [])];
        yield 'a launcher version that is not a string' => [$set(['tools', 'kcode'], 1)];
        yield 'an execution that is not one' => [$set(['tools', 'execution'], 'cloud')];
        yield 'a lock digest that is not one' => [$set(['tools', 'toolchain_lock_sha256'], 'abc')];
        yield 'packages that are not a list' => [$set(['tools', 'packages'], ['phpstan' => '2.4.0'])];
        yield 'a package without a version' => [$set(['tools', 'packages', 0], ['name' => 'phpstan/phpstan'])];
        yield 'a package version that is not a string' => [$set(['tools', 'packages', 0, 'version'], 2)];
        yield 'other limitations' => [$set(['limitations'], ['None.'])];
        yield 'a context that is not one' => [$set(['context'], 'clean')];
        yield 'a state that is not a boolean' => [$set(['context', 'dirty'], 0)];
        yield 'a revision that is not a string' => [$set(['context', 'revision'], 1)];
        yield 'a policy that is not one' => [$set(['policy'], [])];
        yield 'controls that are not a list' => [$set(['policy', 'controls'], ['style' => []])];
        yield 'a control that does not exist' => [$set(['policy', 'controls', 0, 'id'], 'security:dast')];
        yield 'a control name that is not a string' => [$set(['policy', 'controls', 0, 'id'], 1)];
        yield 'a control without its origin' => [$set(['policy', 'controls', 0], ['id' => 'style', 'category' => 'quality', 'command' => ['cs:fix', '--check'], 'required' => true])];
        yield 'a control named twice' => [$set(['policy', 'controls', 1], ['id' => 'style', 'category' => 'quality', 'command' => ['cs:fix', '--check'], 'required' => true, 'origin' => 'profile'])];
        yield 'a control in another category' => [$set(['policy', 'controls', 0, 'category'], 'security')];
        yield 'a command that is not a list of strings' => [$set(['policy', 'controls', 0, 'command'], ['cs:fix', 1])];
        yield 'a required flag that is not a boolean' => [$set(['policy', 'controls', 0, 'required'], 'yes')];
        yield 'an origin that is not one' => [$set(['policy', 'controls', 0, 'origin'], 'caller')];
        yield 'results that are not a list' => [$set(['results'], 'none')];
        yield 'a result too few' => [$set(['results'], [])];
        yield 'a result for another control' => [$set(['results', 0, 'id'], 'static-analysis')];
        yield 'a result that is not one' => [$set(['results', 0], 'passed')];
        yield 'a status that is not one' => [$set(['results', 0, 'status'], 'skipped')];
        yield 'a reason of another status' => [$set(['results', 0, 'reason'], 'findings')];
        yield 'an exit status that is not a number' => [$set(['results', 0, 'exit_code'], '0')];
        yield 'a duration that is not a number' => [$set(['results', 0, 'duration_ms'], 1.5)];
        yield 'evidence that is not a list' => [$set(['results', 0, 'evidence'], 'none')];
        yield 'a report the control does not write' => [$set(['results', 0, 'evidence'], [['file' => 'knowledge.json', 'sha256' => str_repeat('a', 64), 'bytes' => 1]])];
        yield 'a report outside the directory' => [$set(['results', 2, 'evidence', 0, 'file'], '../architecture.json')];
        yield 'a report named twice' => [$set(['results', 2, 'evidence', 1], ['file' => 'architecture.json', 'sha256' => str_repeat('a', 64), 'bytes' => 2])];
        yield 'a report without a digest' => [$set(['results', 2, 'evidence', 0, 'sha256'], 'abc')];
        yield 'a report without its size' => [$set(['results', 2, 'evidence', 0], ['file' => 'architecture.json', 'sha256' => str_repeat('a', 64)])];
        yield 'a report of a negative size' => [$set(['results', 2, 'evidence', 0, 'bytes'], -1)];
        yield 'a report over the size a consumer reads' => [$set(['results', 2, 'evidence', 0, 'bytes'], 67_108_865)];
        yield 'a completed control without its report' => [$set(['results', 2, 'evidence'], [])];
        yield 'a decision that is not one' => [$set(['decision'], 'passed')];
        yield 'an outcome that is not a string' => [$set(['decision', 'outcome'], true)];
        yield 'reasons that are not strings' => [$set(['decision', 'reasons'], [1])];
    }

    /** @param callable(array<string, mixed>): array<string, mixed> $change */
    #[Test]
    #[DataProvider('documentsThatAreNotSummaries')]
    public function aDocumentThatIsNotASummaryIsNotAdmittedWhateverItsDigest(callable $change): void
    {
        $report = $this->file('architecture.json', '{}');
        $this->summary($this->plan(['architecture' => true]), [$this->recorded('style'), $this->recorded('static-analysis'), $this->recorded('architecture', 'passed', [$report])]);

        $this->assertSame(SummaryRefusal::SummaryNotAdmitted, $this->verify($this->rewrite($change)));
    }

    #[Test]
    public function onlyTheExactBytesOfASummaryAreAdmitted(): void
    {
        $this->summary($this->plan(), [$this->recorded('style'), $this->recorded('static-analysis')]);
        $bytes = (string) file_get_contents($this->directory . '/' . AssuranceSummary::FILE);
        $document = json_decode($bytes, true, 16, JSON_THROW_ON_ERROR);
        $this->assertIsArray($document);
        $variants = [
            'not JSON' => 'summary',
            'a JSON list' => "[]\n",
            'compact spelling' => json_encode($document, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES) . "\n",
            'no final line break' => rtrim($bytes),
            'an unknown field' => json_encode([...$document, 'approved' => true], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n",
            'a field given twice' => preg_replace('/"profile": "fast",/', '"profile": "standard",' . "\n" . '    "profile": "fast",', $bytes, 1),
            'nested too deeply' => str_repeat('[', 32) . str_repeat(']', 32),
        ];
        foreach ($variants as $name => $variant) {
            file_put_contents($this->directory . '/' . AssuranceSummary::FILE, (string) $variant);
            $this->assertSame(SummaryRefusal::SummaryNotAdmitted, $this->verify(hash('sha256', (string) $variant)), $name);
        }
    }

    #[Test]
    public function aDecisionThatDoesNotFollowFromTheResultsIsRefused(): void
    {
        $this->summary($this->plan(), [$this->recorded('style', 'failed'), $this->recorded('static-analysis')]);
        foreach ([
            ['outcome' => 'passed', 'reasons' => []],
            ['outcome' => 'passed', 'reasons' => ['control_failed:style']],
            ['outcome' => 'failed', 'reasons' => []],
            ['outcome' => 'incomplete', 'reasons' => ['control_failed:style']],
        ] as $decision) {
            $digest = $this->rewrite(static fn(array $document): array => [...$document, 'decision' => $decision]);
            $this->assertSame(SummaryRefusal::DecisionInconsistent, $this->verify($digest));
        }
    }

    #[Test]
    public function aReportIsCheckedAgainstTheDigestTheSummaryRecords(): void
    {
        $report = $this->file('architecture.json', '{"edges": []}');
        $digest = $this->summary($this->plan(['architecture' => true]), [$this->recorded('style'), $this->recorded('static-analysis'), $this->recorded('architecture', 'failed', [$report])]);
        $this->assertSame(['outcome' => 'failed', 'reasons' => ['control_failed:architecture']], $this->decision($digest));

        file_put_contents($this->directory . '/architecture.json', '{"edges": [1]}');
        $this->assertSame(SummaryRefusal::EvidenceDigestMismatch, $this->verify($digest));
        file_put_contents($this->directory . '/architecture.json', '{"edges": {}}');
        $this->assertSame(SummaryRefusal::EvidenceDigestMismatch, $this->verify($digest));

        unlink($this->directory . '/architecture.json');
        $this->assertSame(SummaryRefusal::EvidenceMissing, $this->verify($digest));

        // A link is not followed, even to the very bytes the summary records.
        file_put_contents($this->directory . '/target', '{"edges": []}');
        symlink($this->directory . '/target', $this->directory . '/architecture.json');
        $this->assertSame(SummaryRefusal::EvidenceMissing, $this->verify($digest));
    }

    /** @return iterable<string, array{string, string, string|null, string}> The scan, the recorded status, the policy threshold and the result */
    public static function scans(): iterable
    {
        yield 'a clean scan recorded as passed' => ['passed', 'passed', 'high', 'verified'];
        yield 'blocking findings recorded as failed' => ['failed', 'failed', 'high', 'verified'];
        yield 'an incomplete scan recorded as an error' => ['incomplete', 'error', 'high', 'verified'];
        yield 'blocking findings recorded as passed' => ['failed', 'passed', 'high', 'evidence-inconsistent'];
        yield 'a clean scan recorded as failed' => ['passed', 'failed', 'high', 'evidence-inconsistent'];
        yield 'an incomplete scan recorded as passed' => ['incomplete', 'passed', 'high', 'evidence-inconsistent'];
        yield 'evidence of another policy' => ['passed', 'passed', 'low', 'evidence-not-verified'];
        yield 'no owner documents' => ['passed', 'passed', null, 'owner-documents-not-admitted'];
    }

    #[Test]
    #[DataProvider('scans')]
    public function scanEvidenceIsVerifiedWithTheOwnerDocumentsAndHasToSayWhatTheSummaryRecords(string $scan, string $status, ?string $threshold, string $reason): void
    {
        $evidence = [$this->file('security-evidence.json', $this->scan($scan)), $this->file('security.sarif', '{"version": "2.1.0"}')];
        $digest = $this->summary($this->plan(['security-scan' => true]), [$this->recorded('style'), $this->recorded('static-analysis'), $this->recorded('security-scan', $status, $evidence)]);

        $this->assertSame($reason, $this->reason($this->verify($digest, documents: null === $threshold ? null : $this->documents($threshold))));
    }

    #[Test]
    public function scanEvidenceOfAnotherSourceOrThatIsNotEvidenceIsRefused(): void
    {
        $verify = function (string $bytes): string {
            $evidence = [$this->file('security-evidence.json', $bytes), $this->file('security.sarif', '{}')];
            $digest = $this->summary($this->plan(['security-scan' => true]), [$this->recorded('style'), $this->recorded('static-analysis'), $this->recorded('security-scan', 'passed', $evidence)]);

            return $this->reason($this->verify($digest, documents: $this->documents()));
        };

        $this->assertSame('verified', $verify($this->scan()));
        $this->assertSame('evidence-context-mismatch', $verify($this->scan('passed', GitRevision::from(str_repeat('e', 40)))));
        $this->assertSame('evidence-not-verified', $verify('{"context": {}}'));
        $this->assertSame('evidence-not-verified', $verify(''));
        // A forged decision inside evidence of the right source does not survive the recomputation.
        $this->assertSame('evidence-not-verified', $verify(str_replace('"passed":false', '"passed":true', $this->scan('failed'))));
    }

    #[Test]
    public function aKnowledgeExportHasToBeSoundAndHasToSayWhatTheSummaryRecords(): void
    {
        $verify = function (string $bytes, string $status): string {
            $digest = $this->summary($this->plan(['documentation' => true]), [$this->recorded('style'), $this->recorded('static-analysis'), $this->recorded('documentation', $status, [$this->file('knowledge.json', $bytes)])]);

            return $this->reason($this->verify($digest));
        };
        $passing = $this->knowledge();
        $failing = $this->knowledge(false);

        $this->assertSame('verified', $verify($passing, 'passed'));
        $this->assertSame('verified', $verify($failing, 'failed'));
        $this->assertSame('evidence-inconsistent', $verify($passing, 'failed'));
        $this->assertSame('evidence-inconsistent', $verify($failing, 'passed'));
        $this->assertSame('evidence-not-verified', $verify('{"passed": true}', 'passed'));
        $this->assertSame('evidence-not-verified', $verify('knowledge', 'passed'));
        $this->assertSame('evidence-not-verified', $verify(str_replace('"role": "overview"', '"role": 1e999', $passing), 'passed'));
        // A changed section no longer matches the digests the export carries.
        $this->assertSame('evidence-not-verified', $verify(str_replace('"role": "overview"', '"role": "manual"', $passing), 'passed'));
        // An export that hides its failed gates is not the output of the command.
        $this->assertSame('evidence-not-verified', $verify(str_replace("\n    \"passed\": false,", "\n    \"passed\": true,", $failing), 'passed'));
    }

    #[Test]
    public function aKnowledgeExportIsNotDecodedWhenTheMemoryLeftToTheProcessIsTooSmall(): void
    {
        // Whitespace after the document keeps the export sound while it makes the file larger.
        $bytes = $this->knowledge() . str_repeat(' ', 1_048_576);
        $results = [$this->recorded('style'), $this->recorded('static-analysis'), $this->recorded('documentation', 'passed', [$this->file('knowledge.json', $bytes)])];
        $digest = $this->summary($this->plan(['documentation' => true]), $results);
        $this->assertSame('verified', $this->reason($this->verify($digest)));

        // Decoding takes twelve times the size of the file, which is more than the 8 MiB left here.
        $configured = \ini_get('memory_limit');
        ini_set('memory_limit', (string) (memory_get_usage(true) + 8_388_608));

        try {
            $verification = $this->verify($digest);
        } finally {
            ini_set('memory_limit', $configured);
        }
        $this->assertSame(SummaryRefusal::EvidenceNotVerified, $verification);
    }

    #[Test]
    public function aKnowledgeExportReplacedAfterItsDigestWasCheckedIsRefused(): void
    {
        $recorded = $this->knowledge();
        $digest = $this->summary($this->plan(['documentation' => true]), [$this->recorded('style'), $this->recorded('static-analysis'), $this->recorded('documentation', 'passed', [$this->file('knowledge.json', $recorded)])]);
        file_put_contents($this->directory . '/project/README.md', "# Example\n\nA guide that changed after the run.\n");
        $replacement = json_encode(KnowledgeExportRecord::fields(new DocumentationKnowledgeExport()->build($this->directory . '/project', false)), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
        $verify = fn(string $bytes): string => $this->reason(AssuranceSummary::verify(ReplacedFileStream::serve($this->directory, 'knowledge.json', $bytes), Sha256::from($digest), $this->source(), documents: null));

        try {
            $this->assertSame('verified', $verify($recorded));
            // Another sound export takes the place of the recorded one between the check of its digest and its inspection.
            $this->assertSame('evidence-digest-mismatch', $verify($replacement));
        } finally {
            ReplacedFileStream::stop();
        }
    }

    #[Test]
    public function aKnowledgeExportBoundToACommitHasToBeOfTheDeclaredRevision(): void
    {
        $executor = new ProcessExecutor($this->directory . '/project');
        if (! $executor->execute('git', ['git', '--version'], false)->success) {
            $this->markTestSkipped('Git is unavailable.');
        }
        $this->knowledge();
        foreach ([
            ['init'],
            ['add', 'composer.json', 'README.md', 'LICENSE', 'src/Service.php'],
            ['-c', 'user.name=Test', '-c', 'user.email=test@example.invalid', '-c', 'commit.gpgsign=false', 'commit', '-m', 'Fixture'],
        ] as $arguments) {
            $command = $executor->execute('git', ['git', ...$arguments], false);
            $this->assertTrue($command->success, $command->stderr);
        }
        $revision = trim($executor->execute('git', ['git', 'rev-parse', 'HEAD'], false)->stdout);
        $bytes = $this->knowledge(provenance: true);
        $verify = function (string $declared) use ($bytes): string {
            $source = new ScannedSource(GitRevision::from($declared), Sha256::from(str_repeat('b', 64)), dirty: false);
            $results = [$this->recorded('style'), $this->recorded('static-analysis'), $this->recorded('documentation', 'passed', [$this->file('knowledge.json', $bytes)])];

            return $this->reason($this->verify($this->summary($this->plan(['documentation' => true]), $results, $source), $source));
        };

        $this->assertSame('verified', $verify($revision));
        // The export names the commit it was measured for, which is not the one the summary declares.
        $this->assertSame('evidence-context-mismatch', $verify(str_repeat('a', \strlen($revision))));
    }
}
