<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use InvalidArgumentException;
use KaririCode\Devkit\Core\AssuranceControl;
use KaririCode\Devkit\Core\AssuranceDecision;
use KaririCode\Devkit\Core\AssuranceExecution;
use KaririCode\Devkit\Core\AssurancePlan;
use KaririCode\Devkit\Core\AssuranceProfile;
use KaririCode\Devkit\Core\AssuranceRun;
use KaririCode\Devkit\Core\AssuranceStatus;
use KaririCode\Devkit\Core\AssuranceSummary;
use KaririCode\Devkit\Core\AssuranceTools;
use KaririCode\Devkit\Core\CheckOutcome;
use KaririCode\Devkit\Core\ControlReason;
use KaririCode\Devkit\Core\ControlResult;
use KaririCode\Devkit\Core\Decoded;
use KaririCode\Devkit\Core\Devkit;
use KaririCode\Devkit\Core\LockedToolsReader;
use KaririCode\Devkit\Core\OwnerDocuments;
use KaririCode\Devkit\Core\PlannedControl;
use KaririCode\Devkit\Core\ProcessExecutor;
use KaririCode\Devkit\Core\ProjectFiles;
use KaririCode\Devkit\Core\RecordedReport;
use KaririCode\Devkit\Core\ReportFile;
use KaririCode\Devkit\Core\SummaryRefusal;
use KaririCode\Devkit\Core\TerminalOutput;
use KaririCode\Devkit\Exception\ConfigurationException;
use KaririCode\Devkit\Exception\DevkitException;
use KaririCode\Devkit\Exception\InvalidAssurancePlanException;
use KaririCode\Devkit\Exception\UnreadableProjectFileException;
use KaririCode\Devkit\Security\DocumentFile;
use KaririCode\Devkit\Security\DocumentWrite;
use KaririCode\Devkit\Security\OwnerFile;
use KaririCode\Devkit\Security\ScannedSource;
use KaririCode\Devkit\Security\SecurityConfiguration;
use KaririCode\Devkit\Security\SecurityPolicy;
use KaririCode\Devkit\ValueObject\GitRevision;
use KaririCode\Devkit\ValueObject\Sha256;
use KaririCode\Devkit\ValueObject\ToolResult;
use Override;
use Throwable;

/**
 * Runs the engineering controls a project selects and gives one decision over them. Every control is an existing kcode
 * command, run as a child of this launcher: its exit status is its result, and a report it writes is recorded by its
 * digest. What a control prints is shown to the caller and never exported.
 *
 * @internal
 */
final class AssureCommand extends AbstractCommand
{
    private const string FILE = '~\A[^\x00]{1,4095}\z~';
    private const string PROJECT_NAME = '~\A[A-Za-z0-9][A-Za-z0-9._/-]{0,254}\z~';

    private const array OPTIONS = [
        'profile' => '/\A[a-z]{1,16}\z/',
        'revision' => GitRevision::PATTERN,
        'source-sha256' => Sha256::PATTERN,
        'state' => ScannedSource::STATE,
        'security-config' => self::FILE,
        'security-config-sha256' => Sha256::PATTERN,
        'security-policy' => self::FILE,
        'security-policy-sha256' => Sha256::PATTERN,
        'evidence' => self::FILE,
        'verify' => self::FILE,
        'sha256' => Sha256::PATTERN,
    ];

    /** The declared source and the owner documents of the security scan: each group is given whole or not at all. */
    private const array SOURCE = ['revision', 'source-sha256', 'state'];
    private const array DOCUMENTS = ['security-config', 'security-config-sha256', 'security-policy', 'security-policy-sha256'];

    /** With `--json` the report has standard output to itself. */
    private bool $json = false;

    /** @param string $launcher The launcher this process was started from: the PHAR, or bin/kcode */
    public function __construct(private readonly string $launcher) {}

    #[Override]
    public function name(): string
    {
        return 'assure';
    }

    #[Override]
    public function description(): string
    {
        return 'Run the selected engineering controls as one decision; --plan shows them, --verify checks an exported summary';
    }

    #[Override]
    public function execute(Devkit $devkit, array $arguments): int
    {
        $position = array_search('--json', $arguments, true);
        $this->json = false !== $position;
        if (false === $position) {
            $options = $this->options($arguments);

            return $this->respond($devkit, $this->mode($options), $options ?? [])->outcome->exitCode();
        }

        ini_set('display_errors', 'stderr');
        unset($arguments[$position]);
        $options = $this->options(array_values($arguments));
        $mode = $this->mode($options);

        try {
            $report = $this->respond($devkit, $mode, $options ?? []);
        } catch (Throwable) {
            $this->error('The assurance command could not complete.');
            $report = new AssureReport($mode, CheckOutcome::Incomplete);
        }
        TerminalOutput::send(STDOUT, json_encode(AssureReportRecord::fields($report), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL);

        return $report->outcome->exitCode();
    }

    #[Override]
    public function supportsJson(): bool
    {
        return true;
    }

    #[Override]
    protected function line(string $message = ''): void
    {
        if ($this->json) {
            TerminalOutput::write(STDERR, $message . PHP_EOL);

            return;
        }
        parent::line($message);
    }

    /** @param array<string, string>|null $options Null when they are not accepted */
    private function mode(?array $options): AssureMode
    {
        return match (true) {
            null === $options => AssureMode::Invalid,
            isset($options['verify']) => AssureMode::Verify,
            isset($options['plan']) => AssureMode::Plan,
            default => AssureMode::Run,
        };
    }

    /** @param array<string, string> $options */
    private function respond(Devkit $devkit, AssureMode $mode, array $options): AssureReport
    {
        if (AssureMode::Invalid === $mode) {
            $this->error('Invalid arguments; see kcode assure --help.');

            return new AssureReport($mode, CheckOutcome::Incomplete);
        }
        if (AssureMode::Verify === $mode) {
            return $this->verify($options);
        }
        $plan = $this->resolvePlan($devkit, $options);
        if (! $plan instanceof AssurancePlan) {
            return new AssureReport($mode, CheckOutcome::Incomplete);
        }
        if (AssureMode::Plan === $mode) {
            $this->plan($plan);

            return new AssureReport($mode, CheckOutcome::Passed, $plan);
        }

        return $this->run($devkit, $plan, $options);
    }

    /** @param array<string, string> $options */
    private function run(Devkit $devkit, AssurancePlan $plan, array $options): AssureReport
    {
        $incomplete = new AssureReport(AssureMode::Run, CheckOutcome::Incomplete, $plan);
        $directory = isset($options['evidence']) ? $this->evidenceDirectory($options['evidence']) : null;
        if (false === $directory) {
            $this->error('--evidence must name an existing directory in which this command can replace its own files.');

            return $incomplete;
        }

        try {
            return $this->assure($devkit, $plan, $options, $directory) ?? $incomplete;
        } catch (Throwable $failure) {
            if (null !== $directory) {
                @unlink($directory . '/' . AssuranceSummary::FILE);
            }
            if ($failure instanceof DevkitException) {
                $this->error($failure->getMessage());
            }
            $this->error('The run could not be completed; nothing is recorded.');

            return $incomplete;
        }
    }

    /**
     * @param array<string, string> $options
     * @return AssurancePlan|null The plan of the selected profile; null, once the refusal is printed, when there is none
     */
    private function resolvePlan(Devkit $devkit, array $options): ?AssurancePlan
    {
        $profile = AssuranceProfile::tryFrom($options['profile'] ?? '');

        try {
            $plan = AssurancePlan::resolve($devkit->context()->assurance, $profile);
            if ($profile instanceof AssuranceProfile || ! isset($options['profile'])) {
                return $plan;
            }
            $this->error('Unknown profile: the profiles are fast and standard.');
        } catch (UnreadableProjectFileException $unreadable) {
            $this->error($unreadable->getMessage());
        } catch (ConfigurationException $refusal) {
            $this->error($refusal->getMessage());
        } catch (DevkitException) {
            $this->error('No Composer project found: run inside a directory tree that has a valid composer.json.');
        } catch (InvalidAssurancePlanException $refusal) {
            $this->error($refusal->diagnostic());
        } catch (InvalidArgumentException $refusal) {
            $this->error($refusal->getMessage());
        }

        return null;
    }

    /**
     * @param array<string, string> $options
     * @return AssureReport|null Null, once the refusal is printed, when no control was run or the result is not recorded
     */
    private function assure(Devkit $devkit, AssurancePlan $plan, array $options, ?string $directory): ?AssureReport
    {
        if (0 !== $this->prepareRun($devkit)) {
            $this->error('The toolchain could not be prepared; no control was run.');

            return null;
        }
        $source = isset($options['revision']) ? $this->source($options) : null;
        $this->line(\sprintf('Assurance run, profile %s', $plan->profile->value));
        $this->line($source instanceof ScannedSource ? \sprintf('Source: revision %s (%s), as declared by the caller.', $source->revision->digits, $this->state($source)) : 'Source: none declared.');
        $this->line();

        $results = [];
        foreach ($plan->controls as $planned) {
            $results[] = $this->control($devkit, $planned, $options, $directory);
        }
        $decision = AssuranceDecision::of($plan->controls, $results);
        // A toolchain that cannot be recorded stops the run before it states a result.
        $tools = null === $directory ? null : $this->tools($devkit);
        $this->conclude($plan, $decision);
        if (null === $directory || ! $source instanceof ScannedSource || ! $tools instanceof AssuranceTools) {
            return new AssureReport(AssureMode::Run, $decision->outcome(), $plan, $results, $decision);
        }
        $digest = $this->record($directory, new AssuranceRun($this->project($devkit), $source, $plan, $results, $tools), $this->documents($options));

        return $digest instanceof Sha256 ? new AssureReport(AssureMode::Run, $decision->outcome(), $plan, $results, $decision, $digest) : null;
    }

    private function prepareRun(Devkit $devkit): int
    {
        if ($this->json) {
            $devkit->useExecutor($devkit->executor()->withAttachedOutputOnStderr());
        }

        return $devkit->prepareToolchain(fn(string $message) => $this->line($message));
    }

    /** @param array<string, string> $options With the three that declare the source */
    private function source(array $options): ScannedSource
    {
        return ScannedSource::declared(GitRevision::from($options['revision']), Sha256::from($options['source-sha256']), $options['state']);
    }

    private function state(ScannedSource $source): string
    {
        return $source->dirty ? 'with uncommitted changes' : 'clean';
    }

    private function removed(AssurancePlan $plan): string
    {
        return 'Removed by the project configuration: ' . implode(', ', array_map(static fn(AssuranceControl $control): string => $control->value, $plan->disabled));
    }

    /** Prints what the configuration removed, then the decision. */
    private function conclude(AssurancePlan $plan, AssuranceDecision $decision): void
    {
        if ([] !== $plan->disabled) {
            $this->line($this->removed($plan));
        }
        $this->line($this->conclusion($decision));
    }

    /** The line that states a decision and how many controls led to it. */
    private function conclusion(AssuranceDecision $decision): string
    {
        $failed = $decision->failedControlCount();

        return match ($decision->outcome()) {
            CheckOutcome::Passed => 'Result: passed. Every selected control passed, or is optional and not available here.',
            CheckOutcome::Failed => \sprintf('Result: failed. %d control(s) reported findings.', $failed),
            CheckOutcome::Incomplete => \sprintf('Result: incomplete. %d control(s) did not complete or are required and not available; %d reported findings.', \count($decision->reasons) - $failed, $failed),
        };
    }

    /**
     * Writes the summary of a run, then verifies it as a consumer does.
     * @return Sha256|null The digest of the summary; null, once the refusal is printed, when no verified summary is left
     */
    private function record(string $directory, AssuranceRun $run, ?OwnerDocuments $documents): ?Sha256
    {
        $summary = $directory . '/' . AssuranceSummary::FILE;
        $bytes = AssuranceSummary::create($run);
        $digest = Sha256::of($bytes);
        if (DocumentWrite::Failed === DocumentFile::write($summary, $bytes)) {
            $this->error('The summary could not be written; the result above is not recorded.');

            return null;
        }
        // The run holds its own export to the check a consumer makes, so it records nothing that check refuses.
        $verification = AssuranceSummary::verify($directory, $digest, $run->source, $documents);
        if ($verification instanceof SummaryRefusal) {
            @unlink($summary);
            $this->error(\sprintf('The reports of this run do not verify (%s), so no summary is recorded. %s', $verification->value, $verification->explanation()));

            return null;
        }
        $this->line('Summary SHA-256: ' . $digest->digits);

        return $digest;
    }

    /**
     * Runs one control and prints its line, followed by what the command printed when it did not pass.
     * @param array<string, string> $options
     */
    private function control(Devkit $devkit, PlannedControl $planned, array $options, ?string $directory): ControlResult
    {
        $control = $planned->control;
        $missing = $this->missing($devkit, $control, $options);
        if ($missing instanceof ControlReason) {
            return $this->report($planned, new ControlResult($control, $missing, exitCode: null, durationMs: 0), '');
        }
        $command = $this->command($planned, $options, $directory);
        $executor = $devkit->executor();
        $run = $executor->execute($control->value, [PHP_BINARY, $this->launcher, $executor->isContainerized() && ! $control->isHostOnly() ? '--docker' : '--no-docker', ...$command], false);
        $printsReport = array_any($control->reports(), static fn(ReportFile $file): bool => null === $file->option());
        $result = new ControlResult($control, $this->reason($run, $control, $printsReport), $run->exitCode, (int) round($run->elapsedSeconds * 1000.0));

        return $this->report(
            $planned,
            null === $directory || AssuranceStatus::Unavailable === $result->reason->status() ? $result : $this->withEvidence($result, $directory, $run->stdout),
            $printsReport ? trim($run->stderr) : trim($run->stdout . "\n" . $run->stderr),
        );
    }

    /**
     * @param array<string, string> $options
     * @return ControlReason|null Why the control cannot run here; null when it can
     */
    private function missing(Devkit $devkit, AssuranceControl $control, array $options): ?ControlReason
    {
        if (AssuranceControl::SecurityScan === $control && ! isset($options['security-config'], $options['revision'])) {
            return ControlReason::InputsNotSupplied;
        }

        return array_all($control->runners(), $devkit->isToolAvailable(...)) ? null : ControlReason::ToolNotInstalled;
    }

    /**
     * @param array<string, string> $options
     * @return list<string> The arguments of the kcode command of the control, with the files it writes its reports to
     */
    private function command(PlannedControl $planned, array $options, ?string $directory): array
    {
        $command = AssuranceControl::SecurityScan === $planned->control ? [...$planned->command, ...$this->scanArguments($options)] : $planned->command;
        foreach ($planned->control->reports() as $file) {
            $option = $file->option();
            if (null !== $directory && null !== $option) {
                $command[] = $option . '=' . $directory . '/' . $file->value;
            }
        }

        return $command;
    }

    /** What the exit status of a command says about its control. */
    private function reason(ToolResult $run, AssuranceControl $control, bool $printsReport): ControlReason
    {
        $reason = match (true) {
            0 === $run->exitCode => ControlReason::Completed,
            ProcessExecutor::NOT_FOUND === $run->exitCode => ControlReason::ToolNotInstalled,
            \in_array($run->exitCode, $control->findingStatuses(), true) => ControlReason::Findings,
            default => ControlReason::UnexpectedExitStatus,
        };

        // A command that completed prints its report; anything else on its standard output is a failure of the command.
        return $printsReport && $reason->status()->isCompleted() && ! json_validate($run->stdout) ? ControlReason::ReportNotAdmitted : $reason;
    }

    /**
     * Names by digest the reports a control left in the evidence directory. A control that completed has to
     * leave every one of them; one that did not may leave what it wrote.
     */
    private function withEvidence(ControlResult $result, string $directory, string $printed): ControlResult
    {
        $reason = $result->reason;
        $evidence = [];
        foreach ($result->control->reports() as $file) {
            $path = $directory . '/' . $file->value;
            $written = null === $file->option() ? AssuranceStatus::Error !== $reason->status() && DocumentWrite::Done === DocumentFile::write($path, $printed) : is_file($path);
            $recorded = $written ? self::recorded($file, $path) : null;
            if ($recorded instanceof RecordedReport) {
                $evidence[] = $recorded;
            } elseif (AssuranceStatus::Error !== $reason->status()) {
                $reason = $written ? ControlReason::ReportNotAdmitted : ControlReason::ReportNotWritten;
            }
        }

        return new ControlResult($result->control, $reason, $result->exitCode, $result->durationMs, $evidence);
    }

    /** The report as the summary names it; null when it is over the size of one, or cannot be read. */
    private static function recorded(ReportFile $file, string $path): ?RecordedReport
    {
        $bytes = @filesize($path);
        $sha256 = false !== $bytes && $bytes <= ReportFile::MAX_BYTES ? Sha256::ofFile($path) : null;

        return false !== $bytes && $sha256 instanceof Sha256 ? new RecordedReport($file, $sha256, $bytes) : null;
    }

    private function report(PlannedControl $planned, ControlResult $result, string $output): ControlResult
    {
        $status = $result->reason->status();
        $note = $result->reason->note();
        if (null !== $result->exitCode && 0 !== $result->exitCode) {
            $note .= \sprintf(' (exit status %d)', $result->exitCode);
        }
        if (AssuranceStatus::Unavailable === $status) {
            $note .= $planned->required ? '; the control is required' : '; the control is optional';
        }
        $this->line(rtrim(\sprintf('  %-16s %-12s %8.2fs  %s', $result->control->value, $status->value, $result->durationMs / 1000, $note)));
        if (AssuranceStatus::Passed !== $status && '' !== $output) {
            $this->line();
            $this->line($output);
            $this->line();
        }

        return $result;
    }

    /**
     * @param array<string, string> $options
     * @return list<string> The owner documents and the declared source, as `kcode security:scan` takes them
     */
    private function scanArguments(array $options): array
    {
        $arguments = [];
        foreach (['config', 'policy'] as $document) {
            // The command runs in the project root, so a relative file is named by its full path.
            $path = realpath($options['security-' . $document]);
            $arguments[] = \sprintf('--%s=%s', $document, false === $path ? $options['security-' . $document] : $path);
            $arguments[] = \sprintf('--%s-sha256=%s', $document, $options['security-' . $document . '-sha256']);
        }

        return [...$arguments, '--revision=' . $options['revision'], '--source-sha256=' . $options['source-sha256'], '--state=' . $options['state']];
    }

    private function plan(AssurancePlan $plan): void
    {
        $this->line(\sprintf('Assurance plan, profile %s', $plan->profile->value));
        $this->line();
        $this->line(\sprintf('  %-16s %-14s %-9s %-8s %s', 'CONTROL', 'CATEGORY', 'REQUIRED', 'SET BY', 'COMMAND'));
        foreach ($plan->controls as $planned) {
            $this->line(\sprintf(
                '  %-16s %-14s %-9s %-8s kcode %s',
                $planned->control->value,
                $planned->control->category(),
                $planned->required ? 'yes' : 'no',
                $planned->origin->value,
                implode(' ', $planned->command),
            ));
        }
        if ([] !== $plan->disabled) {
            $this->line();
            $this->line($this->removed($plan));
        }
    }

    /** @param array<string, string> $options */
    private function verify(array $options): AssureReport
    {
        $incomplete = new AssureReport(AssureMode::Verify, CheckOutcome::Incomplete);
        $documents = $this->documents($options);
        if (isset($options['security-config']) && ! $documents instanceof OwnerDocuments) {
            $this->error('The configuration or the policy was not admitted: each file must exist, hold at most 64 KiB, match its SHA-256 and follow its schema.');

            return $incomplete;
        }
        $source = $this->source($options);

        try {
            $verification = AssuranceSummary::verify($options['verify'], Sha256::from($options['sha256']), $source, $documents);
        } catch (Throwable) {
            $this->error('The summary could not be verified; check the directory and the supplied values.');

            return $incomplete;
        }
        $this->line(\sprintf('Assurance summary for revision %s (%s)', $source->revision->digits, $this->state($source)));
        if ($verification instanceof SummaryRefusal) {
            $this->line(\sprintf('Verification: not verified (%s). %s', $verification->value, $verification->explanation()));
            $this->line('Result: incomplete. Nothing is established about this source.');

            return $incomplete;
        }
        $this->line('Verification: verified. The summary and every report it names match their digests and the given source.');
        foreach ($verification->reasons as $reason) {
            $this->line('  ' . $reason->text());
        }
        $this->line(\sprintf('Result: %s, as the summary records it.', $verification->outcome()->value));

        return new AssureReport(AssureMode::Verify, $verification->outcome(), decision: $verification);
    }

    /**
     * @param array<string, string> $options
     * @return OwnerDocuments|null Null when the documents of the security scan are not given, or are not admitted
     */
    private function documents(array $options): ?OwnerDocuments
    {
        if (! isset($options['security-config'])) {
            return null;
        }
        $configuration = new OwnerFile($options['security-config'], Sha256::from($options['security-config-sha256']))->configuration();
        $policy = new OwnerFile($options['security-policy'], Sha256::from($options['security-policy-sha256']))->policy();

        return $configuration instanceof SecurityConfiguration && $policy instanceof SecurityPolicy ? new OwnerDocuments($configuration, $policy) : null;
    }

    /**
     * @param list<string> $arguments
     * @return array<string, string>|null Every option at most once and in its format, in a combination one mode accepts
     */
    private function options(array $arguments): ?array
    {
        $options = $this->parse($arguments);

        return null !== $options && $this->admissible($options) ? $options : null;
    }

    /**
     * @param list<string> $arguments
     * @return array<string, string>|null Every option at most once and in its format
     */
    private function parse(array $arguments): ?array
    {
        $options = [];
        foreach ($arguments as $argument) {
            if ('--plan' === $argument) {
                [$key, $value, $pattern] = ['plan', '', '/\A\z/'];
            } elseif (1 === preg_match('/\A--([a-z0-9-]+)=(.*)\z/s', $argument, $match)) {
                [$key, $value, $pattern] = [$match[1], $match[2], self::OPTIONS[$match[1]] ?? null];
            } else {
                return null;
            }
            if (null === $pattern || isset($options[$key]) || 1 !== preg_match($pattern, $value)) {
                return null;
            }
            $options[$key] = $value;
        }

        return $options;
    }

    /**
     * @param array<string, string> $options
     * @param list<string>          $names
     */
    private function given(array $options, array $names): int
    {
        return \count(array_intersect_key($options, array_flip($names)));
    }

    /** @param array<string, string> $options */
    private function admissible(array $options): bool
    {
        return $this->complete($options) && match (true) {
            isset($options['verify']) => isset($options['revision'], $options['sha256']) && 0 === $this->given($options, ['profile', 'plan', 'evidence']),
            isset($options['plan']) => \count($options) === $this->given($options, ['plan', 'profile']),
            default => ! isset($options['sha256']) && (! isset($options['evidence']) || isset($options['revision'])),
        };
    }

    /**
     * Whether the declared source and the owner documents are each given whole or not at all. The documents are of use for
     * a declared source only.
     * @param array<string, string> $options
     */
    private function complete(array $options): bool
    {
        $source = $this->given($options, self::SOURCE);
        $documents = $this->given($options, self::DOCUMENTS);
        $declared = \count(self::SOURCE) === $source;

        return ($declared || 0 === $source) && (0 === $documents || ($declared && \count(self::DOCUMENTS) === $documents));
    }

    /** @return string|false The directory by its full path; false when it cannot receive the files of a run */
    private function evidenceDirectory(string $directory): string|false
    {
        $path = realpath($directory);
        if (false === $path || ! is_dir($path)) {
            return false;
        }
        foreach ([AssuranceSummary::FILE, ...array_map(static fn(ReportFile $file): string => $file->value, ReportFile::cases())] as $file) {
            // What an earlier run left is removed first, so nothing of it can pass for a result of this one.
            if (! DocumentFile::writable($path . '/' . $file) || (is_file($path . '/' . $file) && ! @unlink($path . '/' . $file))) {
                return false;
            }
        }

        return $path;
    }

    /** The name the project declares, when it is one a report can carry. */
    private function project(Devkit $devkit): ?string
    {
        $name = $devkit->context()->projectName;

        return 1 === preg_match(self::PROJECT_NAME, $name) ? $name : null;
    }

    /** This launcher and the tools the toolchain manifest requires, at the versions its lock resolves. */
    private function tools(Devkit $devkit): AssuranceTools
    {
        $context = $devkit->context();
        $lock = self::toolchainFile($context->configPath('composer.lock'), LockedToolsReader::MAX_LOCK_BYTES);
        $manifest = self::toolchainFile($context->configPath('composer.json'), LockedToolsReader::MAX_MANIFEST_BYTES);

        return new AssuranceTools(
            kcode: Devkit::version(),
            php: PHP_VERSION,
            execution: $devkit->executor()->isContainerized() ? AssuranceExecution::Docker : AssuranceExecution::Host,
            toolchainLockSha256: null === $lock ? null : Sha256::of($lock),
            packages: LockedToolsReader::read(self::decoded($lock), self::decoded($manifest)),
        );
    }

    /**
     * The bytes of a file of the toolchain; null when there is none. A run does not record one that it could not read as
     * absent.
     *
     * @param int<0, max> $limit
     */
    private static function toolchainFile(string $path, int $limit): ?string
    {
        if (! ProjectFiles::exists($path)) {
            return null;
        }

        return DocumentFile::read($path, $limit) ?? throw (is_readable($path)
            ? UnreadableProjectFileException::tooLarge($path, $limit)
            : UnreadableProjectFileException::atPath($path));
    }

    /** @return array<array-key, mixed> Empty for a file that is missing or holds something else */
    private static function decoded(?string $json): array
    {
        return null === $json ? [] : Decoded::array(json_decode($json, true)) ?? [];
    }

    #[Override]
    public function help(): void
    {
        $this->line(<<<'TEXT'
            Usage: kcode [--docker|--no-docker] assure [--profile=<fast|standard>] [--plan] [--json]
                     [--revision=<commit> --source-sha256=<sha256> --state=<clean|dirty>]
                     [--security-config=<file> --security-config-sha256=<sha256>
                      --security-policy=<file> --security-policy-sha256=<sha256>]
                     [--evidence=<directory>]
                   kcode assure --verify=<directory> --sha256=<sha256>
                     --revision=<commit> --source-sha256=<sha256> --state=<clean|dirty>
                     [the four --security options] [--json]

            Runs the controls a profile selects, each of them an existing kcode command, and gives one result.
            Options are given once, as --name=value.

              --profile         fast or standard. Without it, the profile devkit.php names, or standard.
              --json            Print one console report; diagnostics go to standard error.
              --plan            Print the controls that would run, with their commands, and run nothing.
              --revision, --source-sha256, --state
                                The source the run is declared for, given together. The caller measures them.
              --security-*      The owner documents of the security scan and their SHA-256, given together
                                with the declared source. Without them the security-scan control is unavailable.
              --evidence        Write assurance.json and the reports of the controls into this directory.
                                Needs the declared source. The run checks what it wrote as --verify does,
                                and records no summary that check refuses.
              --verify          Check the assurance.json of a directory and the reports it names against
                                --sha256 and the given source, and repeat its decision.

            Profiles: fast runs style and static-analysis. standard adds tests and dependencies, and
            security-scan as an optional control. devkit.php may add, change or remove controls per profile
            under 'assurance'; kcode assure --plan shows the result. Other controls a project can add:
            mutation, complexity, performance, architecture, documentation, secrets.

            A required control that is unavailable makes the result incomplete. An optional control may be
            unavailable; when it runs, its result counts like any other. No profile starts a scan of an
            image or of a running application.

            Exit codes: 0 every selected control passed; 1 every control completed and findings were reported;
            2 a control did not complete or a required one is unavailable, the input is invalid, or a summary
            does not verify.
            TEXT);
    }
}
