<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use InvalidArgumentException;
use KaririCode\Devkit\Core\AssurancePlan;
use KaririCode\Devkit\Core\AssuranceSummary;
use KaririCode\Devkit\Core\Decoded;
use KaririCode\Devkit\Core\Devkit;
use KaririCode\Devkit\Core\TerminalOutput;
use KaririCode\Devkit\Exception\ConfigurationException;
use KaririCode\Devkit\Exception\DevkitException;
use KaririCode\Devkit\Exception\InvalidAssurancePlanException;
use KaririCode\Devkit\Security\DocumentFile;
use KaririCode\Devkit\Security\SecurityConfiguration;
use KaririCode\Devkit\Security\SecurityPolicy;
use KaririCode\Devkit\Security\TrustedPolicyLoader;
use KaririCode\Devkit\ValueObject\ToolResult;
use Override;
use Throwable;

/**
 * One decision over the engineering controls a project selects. Every control is an existing kcode command,
 * run as a child of this launcher: its exit status is its result, and a report it writes is recorded by its
 * digest. What a control prints is shown to the caller and never exported.
 *
 * @internal
 *
 * @phpstan-import-type Control from AssurancePlan
 * @phpstan-import-type Result from AssuranceSummary
 * @phpstan-import-type Evidence from AssuranceSummary
 * @phpstan-import-type Context from AssuranceSummary
 * @phpstan-import-type Decision from AssuranceSummary
 * @phpstan-import-type Tools from AssuranceSummary
 */
final class AssureCommand extends AbstractCommand
{
    private const string FILE = '~\A[^\x00]{1,4095}\z~';
    private const string DIGEST = '/\A[0-9a-f]{64}\z/';

    private const array OPTIONS = [
        'profile' => '/\A[a-z]{1,16}\z/',
        'revision' => '/\A(?:[0-9a-f]{40}|[0-9a-f]{64})\z/',
        'source-sha256' => self::DIGEST,
        'state' => '/\A(?:clean|dirty)\z/',
        'security-config' => self::FILE,
        'security-config-sha256' => self::DIGEST,
        'security-policy' => self::FILE,
        'security-policy-sha256' => self::DIGEST,
        'evidence' => self::FILE,
        'verify' => self::FILE,
        'sha256' => self::DIGEST,
    ];

    /** The declared source and the owner documents of the security scan: each group is given whole or not at all. */
    private const array SOURCE = ['revision', 'source-sha256', 'state'];
    private const array DOCUMENTS = ['security-config', 'security-config-sha256', 'security-policy', 'security-policy-sha256'];

    private const array NOTES = [
        'completed' => '',
        'findings' => 'the command reported findings',
        'tool-not-installed' => 'a tool of this control is not installed',
        'inputs-not-supplied' => 'needs the declared source and the four --security options',
        'unexpected-exit-status' => 'the command did not complete',
        'report-not-admitted' => 'the command gave no admissible report',
        'report-not-written' => 'a report of the command was not written',
    ];

    private const array REFUSALS = [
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
    ];

    private bool $json = false;
    private string $mode = 'invalid';
    private ?AssurancePlan $selectedPlan = null;

    /** @var list<Result> */
    private array $results = [];

    /** @var Decision|null */
    private ?array $decision = null;

    private ?string $summaryDigest = null;
    private ?bool $verified = null;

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
        $this->resetConsoleReport($arguments);
        if (! $this->json) {
            return $this->executeMode($devkit, $arguments);
        }

        ini_set('display_errors', 'stderr');
        $position = array_search('--json', $arguments, true);
        unset($arguments[$position]);

        try {
            $status = $this->executeMode($devkit, array_values($arguments));
        } catch (Throwable) {
            $this->error('The assurance command could not complete.');
            $status = 2;
        }

        return $this->printAssuranceReport($status);
    }

    /** @param list<string> $arguments */
    private function resetConsoleReport(array $arguments): void
    {
        $this->json = \in_array('--json', $arguments, true);
        $this->mode = 'invalid';
        $this->selectedPlan = null;
        $this->results = [];
        $this->decision = null;
        $this->summaryDigest = null;
        $this->verified = null;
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

    /** @param list<string> $arguments */
    private function executeMode(Devkit $devkit, array $arguments): int
    {
        $options = $this->options($arguments);
        if (null === $options) {
            $this->error('Invalid arguments; see kcode assure --help.');

            return 2;
        }
        if (isset($options['verify'])) {
            $this->mode = 'verify';

            return $this->verify($options);
        }

        $this->mode = isset($options['plan']) ? 'plan' : 'run';
        $plan = $this->resolvePlan($devkit, $options);
        if (! $plan instanceof AssurancePlan) {
            return 2;
        }
        $this->selectedPlan = $plan;
        if (isset($options['plan'])) {
            $this->plan($plan);

            return 0;
        }
        $directory = isset($options['evidence']) ? $this->evidenceDirectory($options['evidence']) : null;
        if (false === $directory) {
            $this->error('--evidence must name an existing directory in which this command can replace its own files.');

            return 2;
        }

        try {
            return $this->assure($devkit, $plan, $options, $directory);
        } catch (Throwable) {
            if (null !== $directory) {
                @unlink($directory . '/' . AssuranceSummary::FILE);
            }
            $this->error('The run could not be completed; nothing is recorded.');

            return 2;
        }
    }

    /**
     * @param array<string, string> $options
     * @return AssurancePlan|null The plan of the selected profile; null, once the refusal is printed, when there is none
     */
    private function resolvePlan(Devkit $devkit, array $options): ?AssurancePlan
    {
        try {
            return AssurancePlan::resolve($devkit->context()->assurance, $options['profile'] ?? null);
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
     */
    private function assure(Devkit $devkit, AssurancePlan $plan, array $options, ?string $directory): int
    {
        if (0 !== $this->prepareRun($devkit)) {
            $this->error('The toolchain could not be prepared; no control was run.');

            return 2;
        }
        $this->line(\sprintf('Assurance run, profile %s', $plan->profile));
        $this->line($this->source($options));
        $this->line();

        $results = [];
        foreach ($plan->controls as $control) {
            $results[] = $this->control($devkit, $control, $options, $directory);
        }
        $decision = AssuranceSummary::decide($plan->controls, $results);
        if ([] !== $plan->disabled) {
            $this->line('Removed by the project configuration: ' . implode(', ', $plan->disabled));
        }
        $this->line($this->conclusion($decision));
        if (null !== $directory) {
            $context = ['revision' => $options['revision'], 'source_sha256' => $options['source-sha256'], 'dirty' => 'dirty' === $options['state']];
            $bytes = AssuranceSummary::create($context, $plan, $results, ['project' => $this->project($devkit), 'tools' => $this->tools($devkit)]);
            if (! $this->record($directory, $bytes, $context, $options)) {
                return 2;
            }
        }

        $this->results = $results;
        $this->decision = $decision;

        return $this->exitStatus($decision['outcome']);
    }

    private function prepareRun(Devkit $devkit): int
    {
        if ($this->json) {
            $devkit->useExecutor($devkit->executor()->withAttachedOutputOnStderr());
        }

        return $devkit->prepareToolchain(fn(string $message) => $this->line($message));
    }

    /** A console report is not the independently verifiable assurance.json evidence. */
    private function printAssuranceReport(int $status): int
    {
        $outcome = match ($status) {
            0 => 'plan' === $this->mode ? 'planned' : 'passed',
            1 => 'failed',
            default => 'incomplete',
        };
        fwrite(STDOUT, json_encode([
            'schema_version' => '1.0',
            'command' => 'assure',
            'mode' => $this->mode,
            'outcome' => $outcome,
            'exit_code' => $status,
            'profile' => $this->selectedPlan?->profile,
            'controls' => $this->selectedPlan->controls ?? [],
            'disabled' => $this->selectedPlan->disabled ?? [],
            'results' => $this->results,
            'decision' => $this->decision,
            'summary_sha256' => $this->summaryDigest,
            'verified' => $this->verified,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL);

        return $status;
    }

    /** @param array<string, string> $options */
    private function source(array $options): string
    {
        return isset($options['revision'])
            ? \sprintf('Source: revision %s (%s), as declared by the caller.', $options['revision'], 'dirty' === $options['state'] ? 'with uncommitted changes' : 'clean')
            : 'Source: none declared.';
    }

    /**
     * The line that states a decision and how many controls led to it.
     * @param Decision $decision
     */
    private function conclusion(array $decision): string
    {
        $count = static fn(string $prefix): int => \count(array_filter($decision['reasons'], static fn(string $reason): bool => str_starts_with($reason, $prefix)));

        return match ($decision['outcome']) {
            'passed' => 'Result: passed. Every selected control passed, or is optional and not available here.',
            'failed' => \sprintf('Result: failed. %d control(s) reported findings.', $count('control_failed:')),
            default => \sprintf(
                'Result: incomplete. %d control(s) did not complete or are required and not available; %d reported findings.',
                \count($decision['reasons']) - $count('control_failed:'),
                $count('control_failed:'),
            ),
        };
    }

    /**
     * Writes the summary of a run, then verifies it as a consumer does.
     * @param Context $context
     * @param array<string, string> $options
     * @return bool Whether the summary is recorded; when it is not, the refusal is printed and no verified summary is left
     */
    private function record(string $directory, string $bytes, array $context, array $options): bool
    {
        $summary = $directory . '/' . AssuranceSummary::FILE;
        if (! DocumentFile::write($summary, $bytes)) {
            $this->error('The summary could not be written; the result above is not recorded.');

            return false;
        }
        // The run holds its own export to the check a consumer makes, so it records nothing that check refuses.
        $verification = AssuranceSummary::verify($directory, hash('sha256', $bytes), $context, $this->documents($options) ?? [null, null]);
        if (! $verification['verified']) {
            @unlink($summary);
            $this->error(\sprintf('The reports of this run do not verify (%s), so no summary is recorded. %s', $verification['reason'], self::REFUSALS[$verification['reason']] ?? ''));

            return false;
        }
        $this->summaryDigest = hash('sha256', $bytes);
        $this->line('Summary SHA-256: ' . $this->summaryDigest);

        return true;
    }

    /** The exit status of a decision: 0 when it passed, 1 when it failed, 2 when it is incomplete. */
    private function exitStatus(string $outcome): int
    {
        return match ($outcome) {
            'passed' => 0,
            'failed' => 1,
            default => 2,
        };
    }

    /**
     * Runs one control and prints its line, followed by what the command printed when it did not pass.
     * @param Control $control
     * @param array<string, string> $options
     * @return Result
     */
    private function control(Devkit $devkit, array $control, array $options, ?string $directory): array
    {
        $id = $control['id'];
        $execution = AssurancePlan::execution($id);
        $reports = AssurancePlan::REPORTS[$id] ?? [];
        $missing = $this->missing($devkit, $id, $execution['runners'], $options);
        if (null !== $missing) {
            return $this->report($control, ['id' => $id, 'status' => 'unavailable', 'reason' => $missing, 'exit_code' => null, 'duration_ms' => 0, 'evidence' => []], '');
        }
        $command = $this->command($control, $reports, $options, $directory);
        $executor = $devkit->executor();
        $run = $executor->execute($id, [PHP_BINARY, $this->launcher, $executor->isContainerized() && ! $execution['host'] ? '--docker' : '--no-docker', ...$command], false);
        $printsReport = \in_array('stdout', $reports, true);
        [$status, $reason] = $this->outcome($run, $execution['findings'], $printsReport);
        $evidence = [];
        if (null !== $directory && 'unavailable' !== $status) {
            [$status, $reason, $evidence] = $this->evidence($directory, $reports, $run, [$status, $reason]);
        }

        return $this->report(
            $control,
            ['id' => $id, 'status' => $status, 'reason' => $reason, 'exit_code' => $run->exitCode, 'duration_ms' => (int) round($run->elapsedSeconds * 1000.0), 'evidence' => $evidence],
            $printsReport ? trim($run->stderr) : trim($run->stdout . "\n" . $run->stderr),
        );
    }

    /**
     * @param list<string> $runners
     * @param array<string, string> $options
     * @return string|null Why the control cannot run here; null when it can
     */
    private function missing(Devkit $devkit, string $id, array $runners, array $options): ?string
    {
        $missing = null;
        foreach ($runners as $runner) {
            $missing = $devkit->isToolAvailable($runner) ? $missing : 'tool-not-installed';
        }
        if ('security-scan' === $id && ! isset($options['security-config'], $options['revision'])) {
            $missing = 'inputs-not-supplied';
        }

        return $missing;
    }

    /**
     * @param Control $control
     * @param array<string, string> $reports
     * @param array<string, string> $options
     * @return list<string> The arguments of the kcode command of the control, with the files it writes its reports to
     */
    private function command(array $control, array $reports, array $options, ?string $directory): array
    {
        $command = 'security-scan' === $control['id'] ? [...$control['command'], ...$this->scanArguments($options)] : $control['command'];
        foreach ($reports as $file => $source) {
            if (null !== $directory && 'stdout' !== $source) {
                $command[] = $source . '=' . $directory . '/' . $file;
            }
        }

        return $command;
    }

    /**
     * @param list<int> $findings The exit statuses by which the command reports findings
     * @return array{string, string} The status of the control and its reason
     */
    private function outcome(ToolResult $run, array $findings, bool $printsReport): array
    {
        [$status, $reason] = match (true) {
            0 === $run->exitCode => ['passed', 'completed'],
            127 === $run->exitCode => ['unavailable', 'tool-not-installed'],
            \in_array($run->exitCode, $findings, true) => ['failed', 'findings'],
            default => ['error', 'unexpected-exit-status'],
        };
        // A command that completed prints its report; anything else on its standard output is a failure of the command.
        if ($printsReport && \in_array($status, ['passed', 'failed'], true) && ! json_validate($run->stdout)) {
            return ['error', 'report-not-admitted'];
        }

        return [$status, $reason];
    }

    /**
     * Names by digest the reports a control left in the evidence directory. A control that completed has to
     * leave every one of them; one that did not may leave what it wrote.
     * @param array<string, string> $reports File name and its origin: `stdout`, or the option that writes it
     * @param array{string, string} $outcome The status of the control and its reason
     * @return array{string, string, list<Evidence>} The status and its reason, which a missing report changes, and the reports
     */
    private function evidence(string $directory, array $reports, ToolResult $run, array $outcome): array
    {
        [$status, $reason] = $outcome;
        $evidence = [];
        foreach ($reports as $file => $source) {
            $path = $directory . '/' . $file;
            $written = 'stdout' === $source ? 'error' !== $status && DocumentFile::write($path, $run->stdout) : is_file($path);
            $bytes = $written ? (int) filesize($path) : 0;
            if ($written && $bytes <= AssuranceSummary::MAX_REPORT_BYTES) {
                $evidence[] = ['file' => $file, 'sha256' => (string) hash_file('sha256', $path), 'bytes' => $bytes];
            } elseif ('error' !== $status) {
                [$status, $reason] = ['error', $written ? 'report-not-admitted' : 'report-not-written'];
            }
        }

        return [$status, $reason, $evidence];
    }

    /**
     * @param Control $control
     * @param Result $result
     * @return Result
     */
    private function report(array $control, array $result, string $output): array
    {
        $note = self::NOTES[$result['reason']] ?? '';
        if (null !== $result['exit_code'] && 0 !== $result['exit_code']) {
            $note .= \sprintf(' (exit status %d)', $result['exit_code']);
        }
        if ('unavailable' === $result['status']) {
            $note .= $control['required'] ? '; the control is required' : '; the control is optional';
        }
        $this->line(rtrim(\sprintf('  %-16s %-12s %8.2fs  %s', $result['id'], $result['status'], $result['duration_ms'] / 1000, $note)));
        if ('passed' !== $result['status'] && '' !== $output) {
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
        $this->line(\sprintf('Assurance plan, profile %s', $plan->profile));
        $this->line();
        $this->line(\sprintf('  %-16s %-14s %-9s %-8s %s', 'CONTROL', 'CATEGORY', 'REQUIRED', 'SET BY', 'COMMAND'));
        foreach ($plan->controls as $control) {
            $this->line(\sprintf(
                '  %-16s %-14s %-9s %-8s kcode %s',
                $control['id'],
                $control['category'],
                $control['required'] ? 'yes' : 'no',
                $control['origin'],
                implode(' ', $control['command']),
            ));
        }
        if ([] !== $plan->disabled) {
            $this->line();
            $this->line('Removed by the project configuration: ' . implode(', ', $plan->disabled));
        }
    }

    /** @param array<string, string> $options */
    private function verify(array $options): int
    {
        $this->verified = false;
        $documents = $this->documents($options);
        if (null === $documents) {
            $this->error('The configuration or the policy was not admitted: each file must exist, hold at most 64 KiB, match its SHA-256 and follow its schema.');

            return 2;
        }
        $dirty = 'dirty' === $options['state'];

        try {
            $verification = AssuranceSummary::verify($options['verify'], $options['sha256'], ['revision' => $options['revision'], 'source_sha256' => $options['source-sha256'], 'dirty' => $dirty], $documents);
        } catch (Throwable) {
            $this->error('The summary could not be verified; check the directory and the supplied values.');

            return 2;
        }
        $this->line(\sprintf('Assurance summary for revision %s (%s)', $options['revision'], $dirty ? 'with uncommitted changes' : 'clean'));
        $decision = $verification['decision'];
        if (null === $decision) {
            $this->line(\sprintf('Verification: not verified (%s). %s', $verification['reason'], self::REFUSALS[$verification['reason']] ?? ''));
            $this->line('Result: incomplete. Nothing is established about this source.');

            return 2;
        }
        $this->verified = true;
        $this->decision = $decision;
        $this->line('Verification: verified. The summary and every report it names match their digests and the given source.');
        foreach ($decision['reasons'] as $reason) {
            $this->line('  ' . $reason);
        }
        $this->line(\sprintf('Result: %s, as the summary records it.', $decision['outcome']));

        return $this->exitStatus($decision['outcome']);
    }

    /**
     * @param array<string, string> $options
     * @return array{SecurityConfiguration|null, SecurityPolicy|null}|null The owner documents of the security scan, when they are given; null when they are not admitted
     */
    private function documents(array $options): ?array
    {
        if (! isset($options['security-config'])) {
            return [null, null];
        }

        try {
            return [
                TrustedPolicyLoader::configuration((string) DocumentFile::read($options['security-config'], 65_536), $options['security-config-sha256']),
                TrustedPolicyLoader::policy((string) DocumentFile::read($options['security-policy'], 65_536), $options['security-policy-sha256']),
            ];
        } catch (InvalidArgumentException) {
            return null;
        }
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
        $source = $this->given($options, self::SOURCE);
        $documents = $this->given($options, self::DOCUMENTS);
        // The owner documents are of use for a declared source only.
        $whole = \in_array($source, [0, 3], true) && (0 === $documents || (4 === $documents && 3 === $source));

        return $whole && match (true) {
            isset($options['verify']) => 3 === $source && isset($options['sha256']) && 0 === $this->given($options, ['profile', 'plan', 'evidence']),
            isset($options['plan']) => \count($options) === 1 + $this->given($options, ['profile']),
            default => ! isset($options['sha256']) && (! isset($options['evidence']) || 3 === $source),
        };
    }

    /** @return string|false The directory by its full path; false when it cannot receive the files of a run */
    private function evidenceDirectory(string $directory): string|false
    {
        $path = realpath($directory);
        if (false === $path || ! is_dir($path)) {
            return false;
        }
        $files = [AssuranceSummary::FILE];
        foreach (AssurancePlan::REPORTS as $reports) {
            array_push($files, ...array_keys($reports));
        }
        foreach ($files as $file) {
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

        return 1 === preg_match('~\A[A-Za-z0-9][A-Za-z0-9._/-]{0,254}\z~', $name) ? $name : null;
    }

    /**
     * This launcher and the tools the toolchain manifest requires, at the versions its lock resolves.
     * @return Tools
     */
    private function tools(Devkit $devkit): array
    {
        $context = $devkit->context();
        $lock = DocumentFile::read($context->configPath('composer.lock'), 16_777_216);
        $required = $this->member(json_decode((string) DocumentFile::read($context->configPath('composer.json'), 1_048_576), true), 'require');
        $packages = $this->packages(json_decode((string) $lock, true), $required);

        return [
            'kcode' => Devkit::version(),
            'php' => PHP_VERSION,
            'execution' => $devkit->executor()->isContainerized() ? 'docker' : 'host',
            'toolchain_lock_sha256' => null === $lock ? null : hash('sha256', $lock),
            'packages' => $packages,
        ];
    }

    /**
     * @param array<mixed> $required The packages the toolchain manifest requires, by name
     * @return list<array{name: string, version: string}> The required packages the lock resolves, ordered by name
     */
    private function packages(mixed $resolved, array $required): array
    {
        $packages = [];
        foreach (['packages', 'packages-dev'] as $section) {
            $locked = array_filter(array_map(fn(array $package): ?array => $this->package($package, $required), Decoded::arrays($this->member($resolved, $section))));
            foreach ($locked as $package) {
                $packages[$package['name']] = $package;
            }
        }
        ksort($packages, SORT_STRING);

        return array_values($packages);
    }

    /**
     * @param array<array-key, mixed> $package
     * @param array<mixed>            $required
     * @return array{name: string, version: string}|null The package of a lock, when the manifest requires it and its name and version are in their format
     */
    private function package(array $package, array $required): ?array
    {
        $name = Decoded::string($package['name'] ?? null);
        $version = Decoded::string($package['version'] ?? null);

        return null === $name || null === $version ? null : $this->locked($name, $version, $required);
    }

    /**
     * @param array<mixed> $required
     * @return array{name: string, version: string}|null
     */
    private function locked(string $name, string $version, array $required): ?array
    {
        return isset($required[$name])
            && 1 === preg_match('~\A[a-z0-9][a-z0-9_.-]{0,99}/[a-z0-9][a-z0-9_.-]{0,99}\z~', $name) && 1 === preg_match('/\A[A-Za-z0-9][A-Za-z0-9.+_-]{0,63}\z/', $version)
            ? ['name' => $name, 'version' => $version]
            : null;
    }

    /** @return array<mixed> What a decoded JSON document holds under a key, when that is an array; an empty array otherwise */
    private function member(mixed $document, string $key): array
    {
        return \is_array($document) ? Decoded::array($document[$key] ?? null) ?? [] : [];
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
