<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Integration;

use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;

use KaririCode\Devkit\Command\AssureCommand;
use KaririCode\Devkit\Command\AssureReport;
use KaririCode\Devkit\Command\AssureReportRecord;
use KaririCode\Devkit\Core\AssuranceControl;
use KaririCode\Devkit\Core\AssuranceDecision;
use KaririCode\Devkit\Core\AssurancePlan;
use KaririCode\Devkit\Core\AssuranceRun;
use KaririCode\Devkit\Core\AssuranceRunReader;
use KaririCode\Devkit\Core\AssuranceRunRecord;
use KaririCode\Devkit\Core\AssuranceSettingsReader;
use KaririCode\Devkit\Core\AssuranceSummary;
use KaririCode\Devkit\Core\AssuranceTools;
use KaririCode\Devkit\Core\ControlReason;
use KaririCode\Devkit\Core\ControlResult;
use KaririCode\Devkit\Core\Devkit;
use KaririCode\Devkit\Core\LockedToolsReader;
use KaririCode\Devkit\Core\OwnerDocuments;
use KaririCode\Devkit\Core\PlannedControl;
use KaririCode\Devkit\Core\ProcessExecutor;
use KaririCode\Devkit\Core\RecordedReport;
use KaririCode\Devkit\Core\ReportFile;
use KaririCode\Devkit\Core\SummaryRefusal;
use KaririCode\Devkit\Exception\AssuranceSummaryBudgetException;
use KaririCode\Devkit\Security\ScannedSource;
use KaririCode\Devkit\Tests\Integration\Support\KcodeTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/**
 * CLI contract of `kcode assure`. Every control is the real kcode command, started as a child of the
 * launcher under test; stand-in executables take the place of the tools those commands run.
 */
#[CoversClass(AssuranceControl::class)]
#[CoversClass(AssuranceDecision::class)]
#[CoversClass(AssurancePlan::class)]
#[CoversClass(AssuranceRun::class)]
#[CoversClass(AssuranceRunReader::class)]
#[CoversClass(AssuranceRunRecord::class)]
#[CoversClass(AssuranceSettingsReader::class)]
#[CoversClass(AssuranceSummary::class)]
#[CoversClass(AssuranceSummaryBudgetException::class)]
#[CoversClass(AssuranceTools::class)]
#[CoversClass(AssureCommand::class)]
#[CoversClass(AssureReport::class)]
#[CoversClass(AssureReportRecord::class)]
#[CoversClass(ControlReason::class)]
#[CoversClass(ControlResult::class)]
#[CoversClass(LockedToolsReader::class)]
#[CoversClass(OwnerDocuments::class)]
#[CoversClass(PlannedControl::class)]
#[CoversClass(RecordedReport::class)]
#[CoversClass(ReportFile::class)]
#[CoversClass(ScannedSource::class)]
#[CoversClass(SummaryRefusal::class)]
final class AssureCommandTest extends KcodeTestCase
{
    private const string REVISION = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
    private const string SOURCE = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';
    private const array TOOLS = ['php-cs-fixer', 'phpstan', 'psalm', 'phpunit', 'infection'];
    private const string NO_ADVISORY = '{"advisories":[],"abandoned":[]}';
    private const string ADVISORY = '{"advisories":{"erusev/parsedown":[{"advisoryId":"PKSA-x5pn-v2gj-rt1g","packageName":"erusev/parsedown","title":"title-canary","cve":"CVE-2019-10905","severity":"high"}]},"abandoned":[]}';
    private const string INCOMPLETE = 'Result: incomplete. Nothing is established about this source.';

    /** Directory of the stand-in tools, their logs, the owner documents and the evidence of a run. */
    private string $directory;

    private string $evidence;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = \dirname($this->projectRoot) . '/assure';
        $this->evidence = $this->directory . '/evidence';
        foreach (['bin', 'log', 'tmp', 'evidence'] as $name) {
            mkdir($this->directory . '/' . $name, 0o700, true);
        }
        // The only directory on the PATH of a run, so a tool that is not installed in the project is found nowhere else.
        symlink(PHP_BINARY, $this->directory . '/bin/php');
        foreach (['mkdir', 'chmod', 'touch', 'git'] as $command) {
            $path = trim((string) shell_exec('command -v ' . $command . ' 2>/dev/null'));
            if ('' !== $path) {
                symlink($path, $this->directory . '/bin/' . $command);
            }
        }
        $this->tool('composer');
    }

    #[Test]
    public function printsItsUsageWithoutAProjectOrATool(): void
    {
        $result = $this->launch(['assure', '--help'], \dirname($this->projectRoot));

        $this->assertSame(0, $result['exitCode'], $result['stderr']);
        $this->assertSame('', $result['stderr']);
        $this->assertStringStartsWith('Usage: kcode [--docker|--no-docker] assure [--profile=<fast|standard>] [--plan]', $result['stdout']);
        $this->assertStringContainsString('Exit codes: 0 every selected control passed;', $result['stdout']);
        $this->assertSame([], $this->started());
    }

    #[Test]
    public function keepsTheEarlierCommandsNextToTheNewOne(): void
    {
        $listing = (string) preg_replace('/\x1b\[[0-9;]*m/', '', $this->launch(['--help'])['stdout']);

        foreach (['assure', 'quality', 'cs:fix', 'analyse', 'test', 'security', 'security:scan', 'secret:scan', 'docs:export', 'docs:architecture'] as $command) {
            $this->assertMatchesRegularExpression(\sprintf('/^  %s +[A-Z]/m', preg_quote($command, '/')), $listing);
        }
    }

    #[Test]
    public function showsThePlanOfAProfileWithoutStartingATool(): void
    {
        $standard = $this->launch(['assure', '--plan']);

        $this->assertSame(0, $standard['exitCode'], $standard['stderr']);
        $this->assertSame(
            "Assurance plan, profile standard\n\n"
            . "  CONTROL          CATEGORY       REQUIRED  SET BY   COMMAND\n"
            . "  style            quality        yes       profile  kcode cs:fix --check\n"
            . "  static-analysis  quality        yes       profile  kcode analyse\n"
            . "  tests            quality        yes       profile  kcode test\n"
            . "  dependencies     security       yes       profile  kcode security\n"
            . "  security-scan    security       no        profile  kcode security:scan\n",
            $standard['stdout'],
        );

        $fast = $this->launch(['assure', '--profile=fast', '--plan']);

        $this->assertSame(0, $fast['exitCode'], $fast['stderr']);
        $this->assertSame(
            "Assurance plan, profile fast\n\n"
            . "  CONTROL          CATEGORY       REQUIRED  SET BY   COMMAND\n"
            . "  style            quality        yes       profile  kcode cs:fix --check\n"
            . "  static-analysis  quality        yes       profile  kcode analyse\n",
            $fast['stdout'],
        );
        $this->assertSame([], $this->started());
        $this->assertSame('', $this->composerCalls());
        $this->assertDirectoryDoesNotExist($this->projectRoot . '/.kcode');
    }

    #[Test]
    public function reportsThePlanWithoutClaimingAdmission(): void
    {
        $result = $this->launch(['assure', '--profile=fast', '--plan', '--json']);
        $report = json_decode($result['stdout'], true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame(0, $result['exitCode']);
        $this->assertSame('planned', $report['outcome']);
        $this->assertSame('plan', $report['mode']);
        $this->assertSame('fast', $report['profile']);
        $this->assertSame(['style', 'static-analysis'], array_column($report['controls'], 'id'));
        $this->assertSame([], $report['results']);
        $this->assertNull($report['decision']);
        $this->assertNull($report['verified']);
        $this->assertSame([], $this->started());
    }

    #[Test]
    public function reportsTheActualRunDecisionWithoutToolOutput(): void
    {
        $this->install();
        $this->tool('phpstan', 1);
        $result = $this->launch(['assure', '--profile=fast', '--json']);
        $report = json_decode($result['stdout'], true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame(1, $result['exitCode']);
        $this->assertSame(1, $report['exit_code']);
        $this->assertSame('failed', $report['outcome']);
        $this->assertSame('failed', $report['decision']['outcome']);
        $this->assertSame(['passed', 'failed'], array_column($report['results'], 'status'));
        $this->assertStringNotContainsString('output-canary', $result['stdout']);
        $this->assertStringContainsString('output-canary-phpstan', $result['stderr']);
    }

    #[Test]
    public function reportsAndVerifiesTheExactRecordedDecision(): void
    {
        $this->install();
        $result = $this->launch(['assure', '--profile=fast', '--evidence=' . $this->evidence, ...$this->source(), '--json']);
        $report = $this->decode($result['stdout']);
        $this->assertSame(0, $result['exitCode'], $result['stderr']);
        $this->assertSame('passed', $report['outcome']);
        $this->assertSame(hash_file('sha256', $this->evidence . '/assurance.json'), $report['summary_sha256']);

        $summary = $this->decode((string) file_get_contents($this->evidence . '/assurance.json'));
        $this->assertSame($summary['decision'], $report['decision']);
        $this->assertSame($summary['results'], $report['results']);

        $verification = $this->launch(['assure', '--verify=' . $this->evidence, '--sha256=' . $report['summary_sha256'], ...$this->source(), '--json']);
        $verified = $this->decode($verification['stdout']);
        $this->assertSame(0, $verification['exitCode'], $verification['stderr']);
        $this->assertTrue($verified['verified']);
        $this->assertSame($summary['decision'], $verified['decision']);
    }

    #[Test]
    public function reportsInvalidArgumentsAsIncomplete(): void
    {
        $result = $this->launch(['assure', '--plan', '--json', '--json']);
        $report = json_decode($result['stdout'], true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame(2, $result['exitCode']);
        $this->assertSame('incomplete', $report['outcome']);
        $this->assertNull($report['decision']);
        $this->assertStringContainsString('Invalid arguments', $result['stderr']);
        $this->assertSame([], $this->started());
    }

    #[Test]
    public function reportsMissingVerificationEvidenceAsIncomplete(): void
    {
        $result = $this->launch(['assure', '--verify=' . $this->projectRoot, '--sha256=' . self::SOURCE, ...$this->source(), '--json']);
        $report = json_decode($result['stdout'], true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame(2, $result['exitCode']);
        $this->assertSame('verify', $report['mode']);
        $this->assertSame('incomplete', $report['outcome']);
        $this->assertFalse($report['verified']);
        $this->assertNull($report['decision']);
    }

    #[Test]
    public function preparesTheToolchainBeforeTheFirstControl(): void
    {
        $result = $this->launch(['assure', '--profile=fast']);

        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertStringContainsString("Installing the toolchain into .kcode/vendor/ ...\n", $result['stdout']);
        $this->assertStringContainsString("Assurance run, profile fast\nSource: none declared.\n", $result['stdout']);
        $this->assertControl($result['stdout'], 'style', 'passed');
        $this->assertControl($result['stdout'], 'static-analysis', 'passed');
    }

    #[Test]
    public function runsEveryControlOfTheProfileAndPasses(): void
    {
        $this->install();
        $result = $this->launch(['assure']);

        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertSame('', $result['stderr']);
        $this->assertStringStartsWith("Assurance run, profile standard\nSource: none declared.\n\n", $result['stdout']);
        foreach (['style', 'static-analysis', 'tests', 'dependencies'] as $control) {
            $this->assertControl($result['stdout'], $control, 'passed');
        }
        // The optional control is shown with the reason it did not run.
        $this->assertControl($result['stdout'], 'security-scan', 'unavailable', 'needs the declared source and the four --security options; the control is optional');
        $this->assertStringEndsWith("\nResult: passed. Every selected control passed, or is optional and not available here.\n", $result['stdout']);
        // What a control that passed printed is not repeated.
        $this->assertStringNotContainsString('canary', $result['stdout']);

        $this->assertSame(['composer', 'php-cs-fixer', 'phpstan', 'phpunit', 'psalm'], $this->started());
        $this->assertStringContainsString(' --dry-run', $this->logged('php-cs-fixer'));
        $this->assertStringStartsWith('analyse ', $this->logged('phpstan'));
        $this->assertStringStartsWith('audit ', $this->logged('composer'));
        // Each tool was started once: a control is one command, run one time.
        foreach ($this->started() as $tool) {
            $this->assertSame(1, substr_count($this->logged($tool), "\n"), $tool);
        }
    }

    #[Test]
    #[DataProvider('findings')]
    public function failsWhenAControlReportsFindings(string $tool, int $exitCode, string $control): void
    {
        $this->install();
        $this->tool($tool, $exitCode);
        $result = $this->launch(['assure']);

        $this->assertSame(1, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertControl($result['stdout'], $control, 'failed', \sprintf('the command reported findings (exit status %d)', $exitCode));
        // The output of the command that did not pass is shown to the caller.
        $this->assertStringContainsString('output-canary-' . $tool, $result['stdout']);
        $this->assertStringEndsWith("\nResult: failed. 1 control(s) reported findings.\n", $result['stdout']);
        // The other controls are run all the same.
        $this->assertSame(['composer', 'php-cs-fixer', 'phpstan', 'phpunit', 'psalm'], $this->started());
    }

    /** @return iterable<string, array{string, int, string}> */
    public static function findings(): iterable
    {
        yield 'files that need fixing' => ['php-cs-fixer', 8, 'style'];
        yield 'files with invalid syntax and files that need fixing' => ['php-cs-fixer', 12, 'style'];
        yield 'PHPStan errors' => ['phpstan', 1, 'static-analysis'];
        yield 'Psalm issues' => ['psalm', 2, 'static-analysis'];
        yield 'failing tests' => ['phpunit', 1, 'tests'];
        yield 'tests with errors' => ['phpunit', 2, 'tests'];
        yield 'a vulnerable dependency' => ['composer', 1, 'dependencies'];
        yield 'a vulnerable and an abandoned dependency' => ['composer', 3, 'dependencies'];
    }

    #[Test]
    #[DataProvider('failures')]
    public function isIncompleteWhenAControlDoesNotComplete(string $tool, int $exitCode, string $control): void
    {
        $this->install();
        $this->tool($tool, $exitCode);
        $this->tool('phpunit', 'phpunit' === $tool ? $exitCode : 1);
        $result = $this->launch(['assure']);

        $this->assertSame(2, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertControl($result['stdout'], $control, 'error', \sprintf('the command did not complete (exit status %d)', $exitCode));
        $this->assertStringContainsString('output-canary-' . $tool, $result['stdout']);
        // Findings next to a failure do not turn the result into a plain failed one.
        $reported = 'phpunit' === $tool ? 0 : 1;
        $this->assertStringEndsWith(\sprintf("\nResult: incomplete. 1 control(s) did not complete or are required and not available; %d reported findings.\n", $reported), $result['stdout']);
    }

    /** @return iterable<string, array{string, int, string}> */
    public static function failures(): iterable
    {
        yield 'a style check that cannot read its configuration' => ['php-cs-fixer', 16, 'style'];
        yield 'an analyser that ends in a fatal error' => ['phpstan', 255, 'static-analysis'];
        yield 'a test runner that ends in a fatal error' => ['phpunit', 255, 'tests'];
        yield 'an audit that cannot reach its source' => ['composer', 100, 'dependencies'];
    }

    #[Test]
    public function isIncompleteWhenARequiredControlIsNotAvailable(): void
    {
        $this->install();
        $this->remove('psalm');
        $result = $this->launch(['assure']);

        $this->assertSame(2, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertControl($result['stdout'], 'static-analysis', 'unavailable', 'a tool of this control is not installed; the control is required');
        $this->assertStringEndsWith("\nResult: incomplete. 1 control(s) did not complete or are required and not available; 0 reported findings.\n", $result['stdout']);
        // The control is not run in part: the analyser that is installed was not started.
        $this->assertSame(['composer', 'php-cs-fixer', 'phpunit'], $this->started());

        // The earlier command still skips the missing analyser and passes; only the unified run requires both.
        $legacy = $this->launch(['analyse']);
        $this->assertSame(0, $legacy['exitCode'], $legacy['stdout'] . $legacy['stderr']);
        $this->assertStringContainsString('psalm not available', $legacy['stdout'] . $legacy['stderr']);
    }

    #[Test]
    public function requiresTheInputsOfARequiredSecurityScan(): void
    {
        $this->install();
        $this->project(['profiles' => ['fast' => ['security-scan' => true]]]);
        $result = $this->launch(['assure', '--profile=fast']);

        $this->assertSame(2, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertControl($result['stdout'], 'security-scan', 'unavailable', 'needs the declared source and the four --security options; the control is required');
        $this->assertStringEndsWith("\nResult: incomplete. 1 control(s) did not complete or are required and not available; 0 reported findings.\n", $result['stdout']);
    }

    #[Test]
    public function toleratesAnOptionalControlThatIsNotAvailableAndCountsItOnceItRuns(): void
    {
        $this->install();
        $this->project(['profiles' => ['fast' => ['mutation' => ['required' => false]]]]);
        $this->remove('infection');
        $missing = $this->launch(['assure', '--profile=fast']);

        $this->assertSame(0, $missing['exitCode'], $missing['stdout'] . $missing['stderr']);
        $this->assertControl($missing['stdout'], 'mutation', 'unavailable', 'a tool of this control is not installed (exit status 127); the control is optional');
        $this->assertStringEndsWith("\nResult: passed. Every selected control passed, or is optional and not available here.\n", $missing['stdout']);

        $this->tool('infection', 1);
        $failing = $this->launch(['assure', '--profile=fast']);

        $this->assertSame(1, $failing['exitCode'], $failing['stdout'] . $failing['stderr']);
        $this->assertControl($failing['stdout'], 'mutation', 'failed', 'the command reported findings (exit status 1)');

        $this->project(['profiles' => ['fast' => ['mutation' => true]]]);
        $this->remove('infection');
        $required = $this->launch(['assure', '--profile=fast']);

        $this->assertSame(2, $required['exitCode'], $required['stdout'] . $required['stderr']);
        $this->assertControl($required['stdout'], 'mutation', 'unavailable', 'a tool of this control is not installed (exit status 127); the control is required');
    }

    #[Test]
    public function appliesTheProfileTheProjectConfigures(): void
    {
        $this->install();
        $this->project(['profile' => 'fast', 'profiles' => ['fast' => [
            'style' => false,
            'tests' => ['arguments' => ['--testsuite=Unit']],
            'mutation' => ['required' => false, 'arguments' => ['--min-msi=80', '--threads=2']],
        ]]]);
        $plan = $this->launch(['assure', '--plan']);

        $this->assertSame(0, $plan['exitCode'], $plan['stderr']);
        $this->assertSame(
            "Assurance plan, profile fast\n\n"
            . "  CONTROL          CATEGORY       REQUIRED  SET BY   COMMAND\n"
            . "  static-analysis  quality        yes       profile  kcode analyse\n"
            . "  tests            quality        yes       project  kcode test --testsuite=Unit\n"
            . "  mutation         quality        no        project  kcode run infection --min-msi=80 --threads=2\n"
            . "\nRemoved by the project configuration: style\n",
            $plan['stdout'],
        );
        $this->assertSame([], $this->started());

        $result = $this->launch(['assure']);

        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertStringContainsString("Assurance run, profile fast\n", $result['stdout']);
        $this->assertStringContainsString("\nRemoved by the project configuration: style\n", $result['stdout']);
        $this->assertSame(['infection', 'phpstan', 'phpunit', 'psalm'], $this->started());
        $this->assertStringContainsString(' --testsuite=Unit', $this->logged('phpunit'));
        $this->assertSame("--min-msi=80 --threads=2\n", $this->logged('infection'));

        // The caller may ask for the other profile, which the project left as it is.
        $standard = $this->launch(['assure', '--profile=standard', '--plan']);
        $this->assertStringStartsWith("Assurance plan, profile standard\n", $standard['stdout']);
        $this->assertStringContainsString('  style            quality        yes       profile  kcode cs:fix --check', $standard['stdout']);
        $this->assertStringNotContainsString('Removed by', $standard['stdout']);
    }

    #[Test]
    public function refusesSettingsOfTheProjectItDoesNotAccept(): void
    {
        $this->install();
        $this->project(['profile' => 'strict-canary']);
        $unknown = $this->launch(['assure']);

        $this->assertSame(2, $unknown['exitCode']);
        $this->assertStringContainsString('assurance: "profile" is fast or standard, and "profiles" is an array.', $unknown['stderr']);
        $this->assertStringNotContainsString('canary', $unknown['stdout'] . $unknown['stderr']);

        // Every profile is checked, also the one this run does not select.
        $this->project(['profiles' => ['standard' => ['tests' => ['required' => 'yes']]]]);
        foreach ([['assure', '--profile=fast'], ['assure', '--profile=fast', '--plan']] as $arguments) {
            $other = $this->launch($arguments);
            $this->assertSame(2, $other['exitCode']);
            $this->assertStringContainsString('assurance.profiles.standard.tests.required: expected true or false.', $other['stderr']);
        }

        file_put_contents($this->projectRoot . '/devkit.php', "<?php\n\nreturn 'not a configuration';\n");
        $invalid = $this->launch(['assure', '--plan']);
        $this->assertSame(2, $invalid['exitCode']);
        $this->assertNotSame('', $invalid['stderr']);

        $this->assertSame([], $this->started());
    }

    #[Test]
    public function refusesAProfileItDoesNotHave(): void
    {
        $result = $this->launch(['assure', '--profile=strict']);

        $this->assertSame(2, $result['exitCode']);
        $this->assertStringContainsString('Unknown profile: the profiles are fast and standard.', $result['stderr']);
        $this->assertSame([], $this->started());
    }

    /** @param list<string> $arguments */
    #[Test]
    #[DataProvider('invalidArguments')]
    public function rejectsArgumentsThatAreNotItsOptionsOnceEach(array $arguments): void
    {
        $result = $this->launch(['assure', ...$arguments]);

        $this->assertSame(2, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertStringContainsString('Invalid arguments; see kcode assure --help.', $result['stderr']);
        $this->assertSame('', $result['stdout']);
        $this->assertSame([], $this->started());
        $this->assertDirectoryDoesNotExist($this->projectRoot . '/.kcode');
    }

    /** @return iterable<string, array{list<string>}> */
    public static function invalidArguments(): iterable
    {
        $source = ['--revision=' . self::REVISION, '--source-sha256=' . self::SOURCE, '--state=clean'];
        $documents = ['--security-config=config.json', '--security-config-sha256=' . self::SOURCE, '--security-policy=policy.json', '--security-policy-sha256=' . self::SOURCE];

        yield 'an option it does not have' => [['--unknown=1']];
        yield 'a positional argument' => [['fast']];
        yield 'a flag with a value' => [['--plan=yes']];
        yield 'an option without a value' => [['--profile']];
        yield 'an option given twice' => [['--profile=fast', '--profile=fast']];
        yield 'a profile name that is not a name' => [['--profile=FAST']];
        yield 'a revision that is not a commit' => [['--revision=main', '--source-sha256=' . self::SOURCE, '--state=clean']];
        yield 'a state that is not one' => [['--revision=' . self::REVISION, '--source-sha256=' . self::SOURCE, '--state=unknown']];
        yield 'a declared source in part' => [['--revision=' . self::REVISION, '--state=clean']];
        yield 'owner documents in part' => [[...$source, '--security-config=config.json', '--security-config-sha256=' . self::SOURCE]];
        yield 'owner documents without a declared source' => [$documents];
        yield 'an evidence directory without a declared source' => [['--evidence=out']];
        yield 'a plan that would also run' => [['--plan', '--evidence=out', ...$source]];
        yield 'a plan for a declared source' => [['--plan', ...$source]];
        yield 'a digest without a summary to verify' => [['--sha256=' . self::SOURCE]];
        yield 'a verification without a digest' => [['--verify=out', ...$source]];
        yield 'a verification without a declared source' => [['--verify=out', '--sha256=' . self::SOURCE]];
        yield 'a verification that names a profile' => [['--verify=out', '--sha256=' . self::SOURCE, '--profile=fast', ...$source]];
        yield 'a verification that would also write' => [['--verify=out', '--sha256=' . self::SOURCE, '--evidence=out', ...$source]];
        yield 'a digest that is not one' => [['--verify=out', '--sha256=abc', ...$source]];
    }

    #[Test]
    public function requiresAComposerProject(): void
    {
        $result = $this->launch(['assure'], \dirname($this->projectRoot));

        $this->assertSame(2, $result['exitCode']);
        $this->assertStringContainsString('No Composer project found: run inside a directory tree that has a valid composer.json.', $result['stderr']);
        $this->assertSame([], $this->started());
    }

    #[Test]
    public function writesTheSummaryAndTheReportsOfTheRunAndVerifiesThem(): void
    {
        $this->install();
        $this->fixture();
        $this->project(['profiles' => ['standard' => ['architecture' => true, 'documentation' => true, 'style' => false]]]);
        $this->lock();
        $documents = $this->scan();
        // What an earlier run left in the directory is not a result of this one.
        file_put_contents($this->evidence . '/assurance.json', 'the summary of an earlier run');
        $result = $this->launch(['assure', '--evidence=' . $this->evidence, ...$this->source(), ...$documents]);

        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertStringContainsString("\nSource: revision " . self::REVISION . " (clean), as declared by the caller.\n", $result['stdout']);
        $this->assertSame(['architecture.json', 'assurance.json', 'knowledge.json', 'security-evidence.json', 'security.sarif'], $this->entries($this->evidence));

        $bytes = (string) file_get_contents($this->evidence . '/assurance.json');
        $this->assertStringEndsWith("\nSummary SHA-256: " . hash('sha256', $bytes) . "\n", $result['stdout']);
        $summary = $this->decode($bytes);
        $this->assertSame(['schema_version', 'project', 'context', 'profile', 'policy', 'results', 'tools', 'decision', 'limitations'], array_keys($summary));
        $this->assertSame(['1.0', ['name' => 'kariricode/demo'], 'standard'], [$summary['schema_version'], $summary['project'], $summary['profile']]);
        $this->assertSame(['revision' => self::REVISION, 'source_sha256' => self::SOURCE, 'dirty' => false], $summary['context']);
        $controls = ['static-analysis', 'tests', 'architecture', 'documentation', 'dependencies', 'security-scan'];
        $this->assertSame($controls, array_column($summary['policy']['controls'], 'id'));
        $this->assertSame(['profile', 'profile', 'project', 'project', 'profile', 'profile'], array_column($summary['policy']['controls'], 'origin'));
        $this->assertSame([true, true, true, true, true, false], array_column($summary['policy']['controls'], 'required'));
        $this->assertSame(['style'], $summary['policy']['disabled']);
        $this->assertSame($controls, array_column($summary['results'], 'id'));
        $this->assertSame(['passed'], array_values(array_unique(array_column($summary['results'], 'status'))));
        $this->assertSame(['outcome' => 'passed', 'reasons' => []], $summary['decision']);
        $this->assertCount(3, $summary['limitations']);

        $files = [];
        foreach ($summary['results'] as $control) {
            foreach ($control['evidence'] as $report) {
                $path = $this->evidence . '/' . $report['file'];
                $this->assertSame([hash_file('sha256', $path), filesize($path)], [$report['sha256'], $report['bytes']], $report['file']);
                $files[$control['id']][] = $report['file'];
            }
        }
        $this->assertSame(['architecture' => ['architecture.json'], 'documentation' => ['knowledge.json'], 'security-scan' => ['security-evidence.json', 'security.sarif']], $files);
        // The reports are the ones the commands give on their own.
        $this->assertSame('kariricode/demo', $this->decode((string) file_get_contents($this->evidence . '/knowledge.json'))['package']['name']);
        $this->assertSame(self::REVISION, $this->decode((string) file_get_contents($this->evidence . '/security-evidence.json'))['context']['revision']);

        $this->assertSame([Devkit::version(), PHP_VERSION, 'host'], [$summary['tools']['kcode'], $summary['tools']['php'], $summary['tools']['execution']]);
        $this->assertSame(hash_file('sha256', $this->projectRoot . '/.kcode/composer.lock'), $summary['tools']['toolchain_lock_sha256']);
        // The tools the toolchain manifest requires, at the versions its lock resolves; nothing they depend on.
        $this->assertNotSame([], $summary['tools']['packages']);
        $this->assertSame($this->required(), array_column($summary['tools']['packages'], 'name'));
        $this->assertSame(['9.9.9'], array_values(array_unique(array_column($summary['tools']['packages'], 'version'))));
        // Nothing a tool printed is exported.
        $this->assertStringNotContainsString('canary', $bytes . file_get_contents($this->evidence . '/security-evidence.json') . file_get_contents($this->evidence . '/security.sarif'));

        // A consumer needs the directory, the digest and the source, and no project.
        $verification = $this->verify($result['stdout'], $documents);
        $this->assertSame(0, $verification['exitCode'], $verification['stdout'] . $verification['stderr']);
        $this->assertSame(
            'Assurance summary for revision ' . self::REVISION . " (clean)\n"
            . "Verification: verified. The summary and every report it names match their digests and the given source.\n"
            . "Result: passed, as the summary records it.\n",
            $verification['stdout'],
        );
    }

    #[Test]
    public function recordsAFailedAndAnIncompleteDecisionAndVerificationRepeatsThem(): void
    {
        $this->install();
        $this->tool('phpunit', 1);
        $failed = $this->launch(['assure', '--evidence=' . $this->evidence, ...$this->source(['state' => 'dirty'])]);

        $this->assertSame(1, $failed['exitCode'], $failed['stdout'] . $failed['stderr']);
        $this->assertStringContainsString("\nSource: revision " . self::REVISION . " (with uncommitted changes), as declared by the caller.\n", $failed['stdout']);
        $summary = $this->decode((string) file_get_contents($this->evidence . '/assurance.json'));
        $this->assertTrue($summary['context']['dirty']);
        $this->assertSame(['outcome' => 'failed', 'reasons' => ['control_failed:tests']], $summary['decision']);
        $this->assertSame(['id' => 'tests', 'status' => 'failed', 'reason' => 'findings', 'exit_code' => 1], \array_slice($summary['results'][2], 0, 4));
        $this->assertSame(['id' => 'security-scan', 'status' => 'unavailable', 'reason' => 'inputs-not-supplied', 'exit_code' => null, 'duration_ms' => 0, 'evidence' => []], $summary['results'][4]);
        $this->assertStringNotContainsString('canary', (string) file_get_contents($this->evidence . '/assurance.json'));

        $verification = $this->verify($failed['stdout'], [], ['state' => 'dirty']);
        $this->assertSame(1, $verification['exitCode'], $verification['stdout'] . $verification['stderr']);
        $this->assertStringContainsString("Verification: verified.", $verification['stdout']);
        $this->assertStringEndsWith("  control_failed:tests\nResult: failed, as the summary records it.\n", $verification['stdout']);

        $this->remove('php-cs-fixer');
        $incomplete = $this->launch(['assure', '--evidence=' . $this->evidence, ...$this->source()]);

        $this->assertSame(2, $incomplete['exitCode'], $incomplete['stdout'] . $incomplete['stderr']);
        $summary = $this->decode((string) file_get_contents($this->evidence . '/assurance.json'));
        $this->assertSame(['outcome' => 'incomplete', 'reasons' => ['required_control_unavailable:style', 'control_failed:tests']], $summary['decision']);

        $verification = $this->verify($incomplete['stdout']);
        $this->assertSame(2, $verification['exitCode'], $verification['stdout'] . $verification['stderr']);
        $this->assertStringEndsWith("  required_control_unavailable:style\n  control_failed:tests\nResult: incomplete, as the summary records it.\n", $verification['stdout']);
        // The summary of the first run is not the one in the directory any more.
        $this->assertSame(2, $this->verify($failed['stdout'], [], ['state' => 'dirty'])['exitCode']);
    }

    #[Test]
    public function countsTheSecurityScanLikeAnyOtherControlOnceItRuns(): void
    {
        $this->install();
        $documents = $this->scan(self::ADVISORY, 1);
        $failed = $this->launch(['assure', '--evidence=' . $this->evidence, ...$this->source(), ...$documents]);

        $this->assertSame(1, $failed['exitCode'], $failed['stdout'] . $failed['stderr']);
        $this->assertControl($failed['stdout'], 'security-scan', 'failed', 'the command reported findings (exit status 1)');
        $this->assertStringContainsString('Result: failed. 1 finding(s) block.', $failed['stdout']);
        $this->assertStringNotContainsString('canary', $failed['stdout'] . file_get_contents($this->evidence . '/assurance.json'));
        $verification = $this->verify($failed['stdout'], $documents);
        $this->assertSame(1, $verification['exitCode'], $verification['stdout'] . $verification['stderr']);
        $this->assertStringEndsWith("  control_failed:security-scan\nResult: failed, as the summary records it.\n", $verification['stdout']);

        // A scan that did not complete leaves its evidence, and the summary says the control ended in an error.
        $documents = $this->scan('not a report', 2);
        $incomplete = $this->launch(['assure', '--evidence=' . $this->evidence, ...$this->source(), ...$documents]);

        $this->assertSame(2, $incomplete['exitCode'], $incomplete['stdout'] . $incomplete['stderr']);
        $this->assertControl($incomplete['stdout'], 'security-scan', 'error', 'the command did not complete (exit status 2)');
        $summary = $this->decode((string) file_get_contents($this->evidence . '/assurance.json'));
        $this->assertSame(['outcome' => 'incomplete', 'reasons' => ['control_error:security-scan']], $summary['decision']);
        $this->assertSame(['security-evidence.json', 'security.sarif'], array_column($summary['results'][4]['evidence'], 'file'));
        $verification = $this->verify($incomplete['stdout'], $documents);
        $this->assertSame(2, $verification['exitCode'], $verification['stdout'] . $verification['stderr']);
        $this->assertStringEndsWith("  control_error:security-scan\nResult: incomplete, as the summary records it.\n", $verification['stdout']);

        // Owner documents the scan does not admit: the control ends in an error and leaves no report.
        $refused = $this->launch(['assure', '--evidence=' . $this->evidence, ...$this->source(), ...\array_slice($documents, 0, 3), '--security-policy-sha256=' . self::SOURCE]);

        $this->assertSame(2, $refused['exitCode'], $refused['stdout'] . $refused['stderr']);
        $this->assertControl($refused['stdout'], 'security-scan', 'error', 'the command did not complete (exit status 2)');
        $this->assertSame(['assurance.json'], $this->entries($this->evidence));

        // Without an evidence directory the scan runs all the same and nothing is written.
        $documents = $this->scan();
        $plain = $this->launch(['assure', ...$this->source(), ...$documents]);

        $this->assertSame(0, $plain['exitCode'], $plain['stdout'] . $plain['stderr']);
        $this->assertControl($plain['stdout'], 'security-scan', 'passed');
        $this->assertStringNotContainsString('Summary SHA-256', $plain['stdout']);
    }

    #[Test]
    public function refusesASummaryOrAReportThatDoesNotVerify(): void
    {
        $this->install();
        $this->fixture();
        $this->project(['profiles' => ['standard' => ['architecture' => true]]]);
        $documents = $this->scan();
        $run = $this->launch(['assure', '--evidence=' . $this->evidence, ...$this->source(), ...$documents]);
        $this->assertSame(0, $run['exitCode'], $run['stdout'] . $run['stderr']);
        $this->assertSame(0, $this->verify($run['stdout'], $documents)['exitCode']);
        $refused = function (string $reason, array $verification): void {
            $this->assertSame(2, $verification['exitCode'], $verification['stdout'] . $verification['stderr']);
            $this->assertStringContainsString(\sprintf("\nVerification: not verified (%s). ", $reason), $verification['stdout']);
            $this->assertStringEndsWith("\n" . self::INCOMPLETE . "\n", $verification['stdout']);
        };

        $refused('summary-digest-mismatch', $this->verify('Summary SHA-256: ' . self::SOURCE, $documents));
        $refused('context-mismatch', $this->verify($run['stdout'], $documents, ['revision' => str_repeat('c', 40)]));
        $refused('context-mismatch', $this->verify($run['stdout'], $documents, ['source-sha256' => str_repeat('c', 64)]));
        $refused('context-mismatch', $this->verify($run['stdout'], $documents, ['state' => 'dirty']));
        // Scan evidence is verified with the owner documents, which the consumer supplies.
        $refused('owner-documents-not-admitted', $this->verify($run['stdout']));

        $other = $this->verify($run['stdout'], [...\array_slice($documents, 0, 3), '--security-policy-sha256=' . self::SOURCE]);
        $this->assertSame(2, $other['exitCode']);
        $this->assertStringContainsString('The configuration or the policy was not admitted', $other['stderr']);

        // Evidence produced under another policy than the one the consumer holds.
        file_put_contents($this->directory . '/other-policy.json', $this->policy('critical'));
        $refused('evidence-not-verified', $this->verify($run['stdout'], [
            ...\array_slice($documents, 0, 2),
            '--security-policy=' . $this->directory . '/other-policy.json',
            '--security-policy-sha256=' . hash_file('sha256', $this->directory . '/other-policy.json'),
        ]));

        $architecture = $this->evidence . '/architecture.json';
        $original = (string) file_get_contents($architecture);
        file_put_contents($architecture, $original . ' ');
        $refused('evidence-digest-mismatch', $this->verify($run['stdout'], $documents));
        unlink($architecture);
        $refused('evidence-missing', $this->verify($run['stdout'], $documents));
        file_put_contents($architecture, $original);
        $this->assertSame(0, $this->verify($run['stdout'], $documents)['exitCode']);

        $summary = $this->evidence . '/assurance.json';
        file_put_contents($summary, str_replace('"outcome": "passed"', '"outcome": "failed"', (string) file_get_contents($summary)));
        $refused('summary-digest-mismatch', $this->verify($run['stdout'], $documents));
        // A digest taken from the changed file does not make it a summary of a run.
        $refused('decision-inconsistent', $this->verify('Summary SHA-256: ' . hash_file('sha256', $summary), $documents));
        unlink($summary);
        $refused('summary-missing', $this->verify($run['stdout'], $documents));
    }

    #[Test]
    public function recordsNoSummaryWhenAReportIsOfAnotherSourceThanTheDeclaredOne(): void
    {
        $executor = new ProcessExecutor($this->projectRoot);
        if (! $executor->execute('git', ['git', '--version'], false)->success) {
            $this->markTestSkipped('Git is unavailable.');
        }
        $this->fixture();
        foreach ([
            ['init'],
            ['add', 'composer.json', 'README.md', 'LICENSE', 'src/Service.php'],
            ['-c', 'user.name=Test', '-c', 'user.email=test@example.invalid', '-c', 'commit.gpgsign=false', 'commit', '-m', 'Fixture'],
        ] as $arguments) {
            $command = $executor->execute('git', ['git', ...$arguments], false);
            $this->assertTrue($command->success, $command->stderr);
        }
        $revision = trim($executor->execute('git', ['git', 'rev-parse', 'HEAD'], false)->stdout);
        $this->install();
        $this->project(['profiles' => ['fast' => ['documentation' => ['arguments' => ['--provenance']]]]]);

        // The export is bound to the commit Git reports; the caller declares the same one.
        $bound = $this->launch(['assure', '--profile=fast', '--evidence=' . $this->evidence, ...$this->source(['revision' => $revision])]);

        $this->assertSame(0, $bound['exitCode'], $bound['stdout'] . $bound['stderr']);
        $this->assertSame($revision, $this->decode((string) file_get_contents($this->evidence . '/knowledge.json'))['revision']);
        $this->assertSame(0, $this->verify($bound['stdout'], [], ['revision' => $revision])['exitCode']);

        // The caller declares another commit than the one the export was measured for.
        $other = $this->launch(['assure', '--profile=fast', '--evidence=' . $this->evidence, ...$this->source()]);

        $this->assertSame(2, $other['exitCode'], $other['stdout'] . $other['stderr']);
        $this->assertControl($other['stdout'], 'documentation', 'passed');
        $this->assertStringContainsString('The reports of this run do not verify (evidence-context-mismatch), so no summary is recorded.', $other['stderr']);
        $this->assertStringNotContainsString('Summary SHA-256', $other['stdout']);
        $this->assertFileDoesNotExist($this->evidence . '/assurance.json');
    }

    #[Test]
    public function countsACommandThatGivesNoReportAsNotCompleted(): void
    {
        $this->install();
        // With this argument the command prints its usage, which is not its report.
        $this->project(['profiles' => ['fast' => ['architecture' => ['arguments' => ['--help']]]]]);
        $result = $this->launch(['assure', '--profile=fast', '--evidence=' . $this->evidence, ...$this->source()]);

        $this->assertSame(2, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertControl($result['stdout'], 'architecture', 'error', 'the command gave no admissible report');
        $this->assertSame(['assurance.json'], $this->entries($this->evidence));
        $summary = $this->decode((string) file_get_contents($this->evidence . '/assurance.json'));
        $this->assertSame(['outcome' => 'incomplete', 'reasons' => ['control_error:architecture']], $summary['decision']);
        $this->assertSame(['error', 'report-not-admitted', 0, []], [$summary['results'][2]['status'], $summary['results'][2]['reason'], $summary['results'][2]['exit_code'], $summary['results'][2]['evidence']]);
    }

    #[Test]
    public function refusesAnEvidenceDirectoryItCannotUseBeforeAnyToolStarts(): void
    {
        $this->install();
        $missing = $this->launch(['assure', '--evidence=' . $this->directory . '/missing', ...$this->source()]);

        $this->assertSame(2, $missing['exitCode']);
        $this->assertStringContainsString('--evidence must name an existing directory in which this command can replace its own files.', $missing['stderr']);

        // A report name that is taken by something this command cannot replace.
        mkdir($this->evidence . '/knowledge.json');
        $taken = $this->launch(['assure', '--evidence=' . $this->evidence, ...$this->source()]);

        $this->assertSame(2, $taken['exitCode']);
        $this->assertStringContainsString('--evidence must name an existing directory', $taken['stderr']);
        $this->assertSame([], $this->started());
    }

    #[Test]
    public function removesTheReportsOfAnEarlierRunItDoesNotWriteAgain(): void
    {
        $this->install();
        foreach (['knowledge.json', 'security-evidence.json', 'security.sarif', 'architecture.json', 'notes.txt'] as $file) {
            file_put_contents($this->evidence . '/' . $file, 'left by an earlier run');
        }
        $result = $this->launch(['assure', '--profile=fast', '--evidence=' . $this->evidence, ...$this->source()]);

        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        // A file that is not one of this command is left alone.
        $this->assertSame(['assurance.json', 'notes.txt'], $this->entries($this->evidence));
    }

    #[Test]
    public function runsItsControlsThroughTheContainerExceptTheOnesOfTheHost(): void
    {
        $this->install();
        $this->fixture();
        $this->project(['profiles' => ['standard' => ['architecture' => true]]]);
        $this->markContainerRunning();
        $result = $this->launch(['--docker', 'assure', '--evidence=' . $this->evidence, ...$this->source()]);

        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $calls = $this->dockerCalls();
        foreach (['php-cs-fixer fix', 'phpstan analyse', 'psalm', 'phpunit', 'composer audit'] as $command) {
            $this->assertMatchesRegularExpression(\sprintf('~ exec -T .*%s~', preg_quote($command, '~')), $calls, $command);
        }
        // No tool ran on the host, and the control of the host gave its report without the container.
        $this->assertSame([], $this->started());
        $this->assertNotNull(json_decode((string) file_get_contents($this->evidence . '/architecture.json'), true));
        $this->assertSame('docker', $this->decode((string) file_get_contents($this->evidence . '/assurance.json'))['tools']['execution']);
    }

    #[Test]
    public function runsNoControlWhenTheToolchainCannotBePrepared(): void
    {
        $composer = $this->directory . '/composer-that-fails';
        file_put_contents($composer, "#!/bin/sh\nexit 1\n");
        chmod($composer, 0o755);
        $result = $this->launch(['assure', '--profile=fast', '--evidence=' . $this->evidence, ...$this->source()], null, ['COMPOSER_BINARY' => $composer]);

        $this->assertSame(2, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertStringContainsString("Installing the toolchain into .kcode/vendor/ ...\n", $result['stdout']);
        $this->assertStringNotContainsString('Assurance run', $result['stdout']);
        $this->assertStringContainsString('The toolchain could not be prepared; no control was run.', $result['stderr']);
        $this->assertSame([], $this->entries($this->evidence));
        $this->assertSame([], $this->started());
    }

    #[Test]
    public function namesTheProjectFileThatItCannotRead(): void
    {
        if (0 === posix_getuid()) {
            $this->markTestSkipped('The superuser reads every file.');
        }
        $this->install();
        // The settings are read before the plan, and the state of the toolchain when it is prepared.
        foreach (['composer.json' => '', '.kcode/state.json' => "✗ The run could not be completed; nothing is recorded.\n"] as $file => $rest) {
            chmod($this->projectRoot . '/' . $file, 0o000);
            $result = $this->launch(['assure', '--profile=fast', '--evidence=' . $this->evidence, ...$this->source()]);
            chmod($this->projectRoot . '/' . $file, 0o600);

            $this->assertSame(
                [2, "✗ Cannot read \"{$this->projectRoot}/{$file}\". Check filesystem permissions.\n" . $rest],
                [$result['exitCode'], $result['stderr']],
                $result['stdout'],
            );
        }
        $this->assertSame([], $this->entries($this->evidence));
        $this->assertSame([], $this->started());
    }

    #[Test]
    public function doesNotRecordALockThatItCannotReadAsAbsent(): void
    {
        if (0 === posix_getuid()) {
            $this->markTestSkipped('The superuser reads every file.');
        }
        $this->install();
        foreach (['composer.lock', 'composer.json'] as $file) {
            chmod($this->projectRoot . '/.kcode/' . $file, 0o000);
            $result = $this->launch(['assure', '--profile=fast', '--evidence=' . $this->evidence, ...$this->source()], environment: ['KCODE_NO_PROVISION' => '1']);
            chmod($this->projectRoot . '/.kcode/' . $file, 0o600);

            $this->assertSame(2, $result['exitCode'], $result['stdout'] . $result['stderr']);
            $this->assertStringEndsWith(
                "✗ Cannot read \"{$this->projectRoot}/.kcode/{$file}\". Check filesystem permissions.\n✗ The run could not be completed; nothing is recorded.\n",
                $result['stderr'],
            );
            $this->assertStringNotContainsString('Result:', $result['stdout']);
            $this->assertNotContains('assurance.json', $this->entries($this->evidence));
        }
    }

    #[Test]
    public function doesNotRecordAToolchainThatItCannotSeeAsAbsent(): void
    {
        if (0 === posix_getuid()) {
            $this->markTestSkipped('The superuser searches every directory.');
        }
        $this->install();
        $this->fixture();
        // No control of this plan needs a tool, so nothing else looks into the directory.
        $this->project(['profiles' => ['fast' => ['style' => false, 'static-analysis' => false, 'tests' => false, 'architecture' => true]]]);
        $arguments = ['assure', '--profile=fast', '--evidence=' . $this->evidence, ...$this->source()];
        chmod($this->projectRoot . '/.kcode', 0o000);
        $result = $this->launch($arguments, environment: ['KCODE_NO_PROVISION' => '1']);
        chmod($this->projectRoot . '/.kcode', 0o700);

        $this->assertSame(
            [2, "✗ Cannot read \"{$this->projectRoot}/.kcode/composer.lock\". Check filesystem permissions.\n✗ The run could not be completed; nothing is recorded.\n"],
            [$result['exitCode'], $result['stderr']],
            $result['stdout'],
        );
        $this->assertNotContains('assurance.json', $this->entries($this->evidence));
        $this->assertSame(0, $this->launch($arguments, environment: ['KCODE_NO_PROVISION' => '1'])['exitCode']);
    }

    #[Test]
    public function doesNotRecordALockThatIsTooLargeToReadAsAbsent(): void
    {
        $this->install();
        foreach (['composer.lock' => LockedToolsReader::MAX_LOCK_BYTES, 'composer.json' => LockedToolsReader::MAX_MANIFEST_BYTES] as $file => $limit) {
            $path = $this->projectRoot . '/.kcode/' . $file;
            $content = (string) file_get_contents($path);
            file_put_contents($path, str_pad($content, $limit + 1));
            $result = $this->launch(['assure', '--profile=fast', '--evidence=' . $this->evidence, ...$this->source()], environment: ['KCODE_NO_PROVISION' => '1']);
            file_put_contents($path, $content);

            $this->assertSame(2, $result['exitCode'], $result['stdout'] . $result['stderr']);
            $this->assertStringEndsWith("✗ Cannot read \"{$path}\": it is larger than {$limit} bytes.\n✗ The run could not be completed; nothing is recorded.\n", $result['stderr']);
            $this->assertNotContains('assurance.json', $this->entries($this->evidence));
        }
    }

    #[Test]
    public function recordsNothingWhenItsSummaryWouldBeLargerThanAConsumerReads(): void
    {
        $this->install();
        foreach (['php-cs-fixer', 'psalm', 'phpunit'] as $tool) {
            $this->remove($tool);
        }
        // JSON writes each of these characters in 12 bytes, so each control of the plan takes about 384 KiB of the summary.
        $change = ['required' => false, 'arguments' => array_fill(0, 32, str_repeat("\u{1F600}", 1024))];
        $this->project(['profiles' => ['fast' => ['style' => $change, 'static-analysis' => $change, 'tests' => $change]]]);
        $result = $this->launch(['assure', '--profile=fast', '--evidence=' . $this->evidence, ...$this->source()]);

        $this->assertSame(2, $result['exitCode'], $result['stdout'] . $result['stderr']);
        // The decision is printed, but no summary carries it.
        $this->assertStringEndsWith("\nResult: passed. Every selected control passed, or is optional and not available here.\n", $result['stdout']);
        $this->assertStringContainsString('The run could not be completed; nothing is recorded.', $result['stderr']);
        $this->assertSame([], $this->entries($this->evidence));
        $this->assertSame([], $this->started());
    }

    #[Test]
    public function recordsNoResultWhenItsSummaryCannotBeWritten(): void
    {
        $this->install();
        // The name of the summary is taken during the run, after the directory was admitted.
        $this->tool('phpstan', 0, 'mkdir ' . escapeshellarg($this->evidence . '/assurance.json'));
        $result = $this->launch(['assure', '--profile=fast', '--evidence=' . $this->evidence, ...$this->source()]);

        $this->assertSame(2, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertStringEndsWith("\nResult: passed. Every selected control passed, or is optional and not available here.\n", $result['stdout']);
        $this->assertStringContainsString('The summary could not be written; the result above is not recorded.', $result['stderr']);
        // Nothing is left beside what took the name, not even a partial summary.
        $this->assertSame(['assurance.json'], $this->entries($this->evidence));
        $this->assertDirectoryExists($this->evidence . '/assurance.json');
    }

    #[Test]
    public function countsAControlWhoseReportCannotBeWrittenAsNotCompleted(): void
    {
        $this->install();
        $this->fixture();
        $this->project(['profiles' => ['fast' => ['architecture' => true]]]);
        // The analyser runs before the architecture control and takes the name of its report.
        $this->tool('phpstan', 0, 'mkdir ' . escapeshellarg($this->evidence . '/architecture.json'));
        $result = $this->launch(['assure', '--profile=fast', '--evidence=' . $this->evidence, ...$this->source()]);

        $this->assertSame(2, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $this->assertControl($result['stdout'], 'architecture', 'error', 'a report of the command was not written');
        $this->assertSame(['architecture.json', 'assurance.json'], $this->entries($this->evidence));
        $summary = $this->decode((string) file_get_contents($this->evidence . '/assurance.json'));
        $this->assertSame(['outcome' => 'incomplete', 'reasons' => ['control_error:architecture']], $summary['decision']);
        $this->assertSame(['error', 'report-not-written', 0, []], [$summary['results'][2]['status'], $summary['results'][2]['reason'], $summary['results'][2]['exit_code'], $summary['results'][2]['evidence']]);
        // The summary is recorded and verifies: it says the control did not complete.
        $verification = $this->verify($result['stdout']);
        $this->assertSame(2, $verification['exitCode'], $verification['stdout'] . $verification['stderr']);
        $this->assertStringEndsWith("\nVerification: verified. The summary and every report it names match their digests and the given source.\n  control_error:architecture\nResult: incomplete, as the summary records it.\n", $verification['stdout']);
    }

    #[Test]
    public function describesOnlyTheLockedPackagesThatAreInTheirFormat(): void
    {
        $this->install();
        $packages = array_map(static fn(string $name): array => ['name' => $name, 'version' => '9.9.9'], $this->required());
        file_put_contents($this->projectRoot . '/.kcode/composer.lock', json_encode(
            ['packages' => ['not a package', 42, null, ...$packages], 'packages-dev' => 'not a list'],
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES,
        ));
        $result = $this->launch(['assure', '--profile=fast', '--evidence=' . $this->evidence, ...$this->source()]);

        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        $tools = $this->decode((string) file_get_contents($this->evidence . '/assurance.json'))['tools'];
        $this->assertSame($this->required(), array_column($tools['packages'], 'name'));
        $this->assertSame(['9.9.9'], array_values(array_unique(array_column($tools['packages'], 'version'))));
        $this->assertSame(hash_file('sha256', $this->projectRoot . '/.kcode/composer.lock'), $tools['toolchain_lock_sha256']);
    }

    /**
     * @param list<string> $arguments
     * @param array<string, string> $environment Variables that replace the ones of a run
     * @return array{exitCode: int, stdout: string, stderr: string}
     */
    private function launch(array $arguments, ?string $workingDirectory = null, array $environment = []): array
    {
        return $this->kcode($arguments, $workingDirectory, [
            'PATH' => $this->directory . '/bin',
            'TMPDIR' => $this->directory . '/tmp',
            'COMPOSER_BINARY' => $this->directory . '/bin/composer',
            ...$environment,
        ]);
    }

    /**
     * Verifies the evidence directory as a consumer does: outside the project, with the digest a run printed.
     * @param list<string> $documents
     * @param array<string, string> $source
     * @return array{exitCode: int, stdout: string, stderr: string}
     */
    private function verify(string $output, array $documents = [], array $source = []): array
    {
        $this->assertSame(1, preg_match('/^Summary SHA-256: ([0-9a-f]{64})$/m', $output, $match), $output);

        return $this->launch(['assure', '--verify=' . $this->evidence, '--sha256=' . ($match[1] ?? ''), ...$this->source($source), ...$documents], $this->directory);
    }

    /**
     * @param array<string, string> $overrides
     * @return list<string>
     */
    private function source(array $overrides = []): array
    {
        $options = array_replace(['revision' => self::REVISION, 'source-sha256' => self::SOURCE, 'state' => 'clean'], $overrides);

        return array_map(static fn(string $name, string $value): string => "--{$name}={$value}", array_keys($options), array_values($options));
    }

    /** Installs the toolchain as the first tool command does, then puts a stand-in that passes in place of every tool. */
    private function install(): void
    {
        $result = $this->launch(['run', 'infection']);
        $this->assertSame(0, $result['exitCode'], $result['stdout'] . $result['stderr']);
        foreach (self::TOOLS as $tool) {
            $this->tool($tool);
        }
    }

    /**
     * A stand-in for a tool: it logs how it was started, runs the given shell command, prints a line no export may
     * hold, and ends with the given status. The Composer of a run also installs the toolchain, so the stand-in for
     * Composer hands every command but an audit to the stand-in of KcodeTestCase.
     */
    private function tool(string $name, int $exitCode = 0, string $command = ''): void
    {
        $path = 'composer' === $name ? $this->directory . '/bin/composer' : $this->projectRoot . '/.kcode/vendor/bin/' . $name;
        $installer = \dirname($this->projectRoot) . '/bin/composer';
        file_put_contents($path, \sprintf(
            "#!/bin/sh\n%sprintf '%%s\\n' \"\$*\" >> %s\n%secho output-canary-%s\nexit %d\n",
            'composer' === $name ? '[ "$1" = audit ] || exec ' . escapeshellarg($installer) . " \"\$@\"\n" : '',
            escapeshellarg($this->directory . '/log/' . $name),
            '' === $command ? '' : $command . "\n",
            $name,
            $exitCode,
        ));
        chmod($path, 0o755);
    }

    private function remove(string $tool): void
    {
        unlink($this->projectRoot . '/.kcode/vendor/bin/' . $tool);
    }

    /** @return list<string> The tools whose stand-in was started, in byte order */
    private function started(): array
    {
        return $this->entries($this->directory . '/log');
    }

    private function logged(string $tool): string
    {
        return (string) file_get_contents($this->directory . '/log/' . $tool);
    }

    /** @return list<string> */
    private function entries(string $directory): array
    {
        $entries = array_values(array_diff((array) scandir($directory), ['.', '..']));
        sort($entries, SORT_STRING);

        return array_map(strval(...), $entries);
    }

    /** @param array<string, mixed> $assurance The `assurance` entry of devkit.php */
    private function project(array $assurance): void
    {
        file_put_contents($this->projectRoot . '/devkit.php', "<?php\n\nreturn " . var_export(['assurance' => $assurance], true) . ";\n");
    }

    /** A project whose documentation gates pass. */
    private function fixture(): void
    {
        file_put_contents($this->projectRoot . '/README.md', "# Demo\n");
        file_put_contents($this->projectRoot . '/LICENSE', 'MIT');
        file_put_contents($this->projectRoot . '/src/Service.php', '<?php /** Service. */ class Service {}');
    }

    /** @return list<string> The packages the toolchain manifest requires, in byte order */
    private function required(): array
    {
        $manifest = $this->decode((string) file_get_contents($this->projectRoot . '/.kcode/composer.json'));
        $required = array_map(strval(...), array_keys($manifest['require']));
        sort($required, SORT_STRING);

        return $required;
    }

    /** A toolchain lock that resolves every required tool, and one package the tools depend on. */
    private function lock(): void
    {
        $packages = array_map(static fn(string $name): array => ['name' => $name, 'version' => '9.9.9'], $this->required());
        $packages[] = ['name' => 'fixture/transitive', 'version' => '1.0.0'];
        file_put_contents($this->projectRoot . '/.kcode/composer.lock', json_encode(['packages' => $packages, 'packages-dev' => []], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
    }

    /**
     * The owner documents of a security scan whose only provider is a stand-in that answers like `composer audit`.
     * @return list<string> The four options that name them
     */
    private function scan(string $stdout = self::NO_ADVISORY, int $exitCode = 0): array
    {
        if ('Linux' !== PHP_OS_FAMILY) {
            $this->markTestSkipped('The pinned provider path supports Linux only.');
        }
        file_put_contents($this->projectRoot . '/composer.lock', '{"packages":[],"packages-dev":[]}');
        $tool = $this->directory . '/composer-audit';
        file_put_contents($tool, \sprintf("#!/bin/sh\nprintf '%%s' %s\nexit %d\n", escapeshellarg($stdout), $exitCode));
        chmod($tool, 0o700);
        $configuration = $this->directory . '/config.json';
        file_put_contents($configuration, json_encode([
            'schema_version' => '1.0',
            'required' => ['composer-audit'],
            'providers' => [[
                'id' => 'composer-audit', 'version' => '2.8.12', 'path' => $tool, 'sha256' => (string) hash_file('sha256', $tool),
                'timeout_ms' => 20_000, 'output_bytes' => 1_048_576,
            ]],
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
        $policy = $this->directory . '/policy.json';
        file_put_contents($policy, $this->policy('high'));

        return [
            '--security-config=' . $configuration,
            '--security-config-sha256=' . hash_file('sha256', $configuration),
            '--security-policy=' . $policy,
            '--security-policy-sha256=' . hash_file('sha256', $policy),
        ];
    }

    private function policy(string $threshold): string
    {
        return json_encode(['minimum_blocking_severity' => $threshold, 'schema_version' => '1.0'], JSON_THROW_ON_ERROR);
    }

    private function assertControl(string $output, string $id, string $status, string $note = ''): void
    {
        $this->assertMatchesRegularExpression(
            \sprintf('/^  %s +%s +[0-9]+\.[0-9]{2}s%s$/m', preg_quote($id, '/'), $status, '' === $note ? '' : '  ' . preg_quote($note, '/')),
            $output,
        );
    }

    /** @return array<string, mixed> */
    private function decode(string $bytes): array
    {
        $decoded = json_decode($bytes, true, 64, JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);

        /** @var array<string, mixed> $decoded */
        return $decoded;
    }
}
