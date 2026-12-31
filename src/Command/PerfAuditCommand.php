<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use InvalidArgumentException;

use const JSON_PRETTY_PRINT;
use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;

use KaririCode\Devkit\Core\BundledFiles;
use KaririCode\Devkit\Core\Decoded;
use KaririCode\Devkit\Core\Devkit;
use KaririCode\Devkit\Exception\DevkitException;
use KaririCode\Devkit\Exception\IncompletePerformanceScanException;
use KaririCode\Devkit\Performance\AcceptedFinding;
use KaririCode\Devkit\Performance\AuditOutcome;
use KaririCode\Devkit\Performance\AuditRequest;
use KaririCode\Devkit\Performance\AuditScan;
use KaririCode\Devkit\Performance\AuditScanReader;
use KaririCode\Devkit\Performance\AuditScope;
use KaririCode\Devkit\Performance\PerformanceEvidence;
use KaririCode\Devkit\Performance\PerformancePolicyEngine;
use KaririCode\Devkit\Performance\PerformanceSarifRecord;
use KaririCode\Devkit\Performance\PerformanceSettings;
use KaririCode\Devkit\Security\DocumentFile;
use KaririCode\Devkit\Security\DocumentWrite;
use KaririCode\Devkit\Security\Workspace;
use KaririCode\Devkit\ValueObject\PrintableText;
use KaririCode\Devkit\ValueObject\Refusal;
use KaririCode\Devkit\ValueObject\Sha256;
use KaririCode\Devkit\ValueObject\ToolResult;
use Override;
use RuntimeException;

/**
 * Reports the loops whose cost grows with the square of the array they work on (`kcode perf:audit`), with the bundled
 * scanner (resources/quality/perf-audit.php) and nikic/php-parser from the toolchain. Each rule rests on a measurement
 * (ADR-027); the audit reads the source and changes nothing.
 *
 * Exit 0 passed, 1 a finding the baseline does not accept or a stale baseline entry, 2 the audit
 * could not run, or a file cannot be read or does not parse.
 *
 * @internal
 */
final class PerfAuditCommand extends AbstractPerformanceCommand
{
    /** The deepest nesting that is decoded. */
    private const int MAX_DEPTH = 8;

    /** The longest that a scan may take: 15 minutes. */
    private const int SCAN_SECONDS = 900;

    /** How a scan that ended exits: 2 when its report names a file that it did not judge. */
    private const array ENDED = [0, 2];

    /** What the scanner writes before the reason why it scans nothing, and what the command writes there. */
    private const string SCANNER = 'perf-audit: ';
    private const string NOT_SCANNED = 'The performance scanner did not complete: ';

    /** The reason of the scanner when the toolchain of the project is incomplete. */
    private const string WITHOUT_PARSER = 'nikic/php-parser is not installed in .kcode/vendor; run kcode init first.';

    /** The reasons that the scanner gives before the path they are about. */
    private const array ABOUT_A_PATH = ['no such path: ', 'outside the project root: '];

    #[Override]
    public function name(): string
    {
        return 'perf:audit';
    }

    #[Override]
    public function description(): string
    {
        return 'Report the loops whose cost grows with the square of their array (KC-PERF rules, each proved by measurement)';
    }

    #[Override]
    protected function usage(): string
    {
        return 'kcode perf:audit [<path>...] [--baseline=<file>] [--sarif=<file>] [--json]';
    }

    #[Override]
    public function requiresToolchain(): bool
    {
        return true;
    }

    #[Override]
    public function execute(Devkit $devkit, array $arguments): int
    {
        $request = $this->request($arguments);
        if (! $request instanceof AuditRequest) {
            $this->error('Usage: ' . $this->usage());

            return 2;
        }

        try {
            $context = $devkit->context();
            $policy = PerformanceSettings::policy($context->performance);
            $baseline = $this->baseline($devkit, $request->baseline ?? $policy->baseline);
            $scan = $this->scan($devkit, [] !== $request->paths ? $request->paths : $context->relativeSourceDirs());
        } catch (DevkitException|InvalidArgumentException|RuntimeException $exception) {
            $this->error($exception->getMessage());

            return 2;
        }
        if ($scan instanceof Refusal) {
            return $this->refuse($scan, 2);
        }

        $evaluation = new PerformancePolicyEngine()->evaluate($policy, $scan->findings, $baseline, new AuditScope($scan->scope, $scan->parseErrors));
        $outcome = new AuditOutcome($scan, $evaluation);
        $evidence = new PerformanceEvidence($this->revision($devkit), $outcome);

        if (null !== $request->sarif && DocumentWrite::Failed === DocumentFile::write($request->sarif, json_encode(PerformanceSarifRecord::fields($outcome, Devkit::version()), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n")) {
            $this->error('Cannot write the SARIF report ' . $request->sarif . '.');

            return 2;
        }

        return $request->json ? $this->printEvidence($evidence) : $this->summary($outcome);
    }

    /** @param list<string> $arguments */
    private function request(array $arguments): ?AuditRequest
    {
        $baseline = $this->option($arguments, 'baseline');
        $sarif = $this->option($arguments, 'sarif');
        $paths = $this->positional($arguments);
        $known = [...$paths, '--json', '--baseline=' . ($baseline ?? ''), '--sarif=' . ($sarif ?? '')];

        return [] === array_diff($arguments, $known) && $this->acceptable($baseline, $sarif)
            ? new AuditRequest($paths, $baseline, $sarif, json: \in_array('--json', $arguments, true))
            : null;
    }

    /** Whether the options name files: a baseline, and a SARIF report in an existing directory. */
    private function acceptable(?string $baseline, ?string $sarif): bool
    {
        return '' !== $baseline && (null === $sarif || DocumentFile::writable($sarif));
    }

    /**
     * The accepted findings of the baseline file, relative to the project root; none without a file.
     *
     * @return array<string, AcceptedFinding> By baseline key
     */
    private function baseline(Devkit $devkit, ?string $file): array
    {
        if (null === $file) {
            return [];
        }

        return PerformancePolicyEngine::loadBaseline(str_starts_with($file, '/') ? $file : $devkit->context()->rootPath($file));
    }

    /** @param list<string> $paths */
    private function scan(Devkit $devkit, array $paths): AuditScan|Refusal
    {
        $source = BundledFiles::script('perf-audit.php');
        $workspace = $this->privateDirectory($devkit);

        try {
            $result = $devkit->executor()->execute('perf-audit', [
                'php',
                $this->privateFile($workspace, 'perf-audit.php', $source),
                '--root=' . $devkit->context()->projectRoot,
                '--provider-sha256=' . Sha256::of($source)->digits,
                '--provider-version=' . Devkit::version(),
                ...$paths,
            ], timeoutSeconds: self::SCAN_SECONDS);
        } finally {
            Workspace::remove($workspace);
        }

        if (! \in_array($result->exitCode, self::ENDED, true)) {
            throw IncompletePerformanceScanException::executionFailed($result->exitCode);
        }

        $report = Decoded::map(json_decode($result->stdout, true, self::MAX_DEPTH)) ?? [];

        return [] === $report ? $this->notScanned($result, $paths) : AuditScanReader::read($report, $result->exitCode);
    }

    /**
     * Why the scanner wrote no report. Only a reason it is known to give, about a path it was given, is repeated: the
     * rest of what a process writes is not.
     *
     * @param list<string> $paths
     */
    private function notScanned(ToolResult $result, array $paths): Refusal
    {
        $diagnostic = rtrim($result->stderr, "\r\n");
        if (self::SCANNER . self::WITHOUT_PARSER === $diagnostic) {
            return new Refusal(self::NOT_SCANNED . self::WITHOUT_PARSER);
        }
        foreach ($paths as $path) {
            foreach (self::ABOUT_A_PATH as $reason) {
                if (self::SCANNER . $reason . $path === $diagnostic) {
                    return new Refusal(self::NOT_SCANNED . $reason . PrintableText::ofPath($path)->text);
                }
            }
        }

        throw IncompletePerformanceScanException::invalidReport($result->exitCode);
    }

    private function summary(AuditOutcome $outcome): int
    {
        $status = $outcome->status();
        $scan = $outcome->scan;
        $evaluation = $outcome->evaluation;
        $this->line(\sprintf(
            'perf:audit %s: %d file(s) in %d ms, %d finding(s), %d accepted by the baseline',
            $status->value,
            $scan->filesScanned,
            $scan->durationMs,
            \count($evaluation->blocking),
            $evaluation->accepted,
        ));
        foreach ($evaluation->blocking as $finding) {
            $this->line(\sprintf('  %s:%d %s: %s', $finding->subject, $finding->line, $finding->rule->value, $finding->rule->summary()));
            $this->line('      ' . $finding->rule->remedy());
        }
        foreach ($evaluation->staleBaseline as $key) {
            $this->error('Stale baseline entry, remove it: ' . $key);
        }
        foreach ($scan->parseErrors as $file) {
            $this->error((\in_array($file, $scan->unreadable, true) ? 'Cannot read: ' : 'Does not parse: ') . $file);
        }

        return $status->exitCode();
    }
}
