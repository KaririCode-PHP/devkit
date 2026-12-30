<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Command;

use InvalidArgumentException;

use const JSON_PRETTY_PRINT;
use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;

use JsonException;
use KaririCode\Devkit\Core\Decoded;
use KaririCode\Devkit\Core\Devkit;
use KaririCode\Devkit\Exception\DevkitException;
use KaririCode\Devkit\Exception\IncompletePerformanceScanException;
use KaririCode\Devkit\Exception\InvalidPerformanceScanTargetException;
use KaririCode\Devkit\Performance\AuditScope;
use KaririCode\Devkit\Performance\PerformanceEvidence;
use KaririCode\Devkit\Performance\PerformanceFinding;
use KaririCode\Devkit\Performance\PerformanceFindingReader;
use KaririCode\Devkit\Performance\PerformancePolicyEngine;
use KaririCode\Devkit\Performance\PerformanceReport;
use KaririCode\Devkit\Performance\PerformanceSettings;
use KaririCode\Devkit\Security\DocumentFile;
use KaririCode\Devkit\Security\Workspace;
use KaririCode\Devkit\ValueObject\ToolResult;
use Override;
use RuntimeException;

/**
 * `kcode perf:audit`: reports the loops whose cost grows with the square of the array they work on,
 * with the bundled scanner (resources/quality/perf-audit.php) and nikic/php-parser from the
 * toolchain. Each rule rests on a measurement (ADR-027); the audit reads the source and changes nothing.
 *
 * Exit 0 passed, 1 a finding the baseline does not accept or a stale baseline entry, 2 the audit
 * could not run or a file does not parse.
 *
 * @internal
 *
 * @phpstan-type Options array{json: bool, baseline: ?string, sarif: ?string, paths: list<string>}
 * @phpstan-type Scan array{scope: list<string>, files_scanned: int, parse_errors: list<string>, duration_ms: int, findings: list<PerformanceFinding>}
 */
final class PerfAuditCommand extends AbstractPerformanceCommand
{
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
        $options = $this->options($arguments);
        if (null === $options) {
            $this->error('Usage: ' . $this->usage());

            return 2;
        }

        try {
            $context = $devkit->context();
            $policy = PerformanceSettings::policy($context->performance);
            $baseline = $this->baseline($devkit, $options['baseline'] ?? $policy->baseline);
            $scan = $this->scan($devkit, [] !== $options['paths'] ? $options['paths'] : $context->relativeSourceDirs());
        } catch (DevkitException|InvalidArgumentException|RuntimeException $exception) {
            $this->error($exception->getMessage());

            return 2;
        }

        $evaluation = new PerformancePolicyEngine()->evaluate($policy, $scan['findings'], $baseline, new AuditScope($scan['scope'], $scan['parse_errors']));
        $status = match (true) {
            [] !== $scan['parse_errors'] => 'incomplete',
            $evaluation['passed'] => 'passed',
            default => 'failed',
        };
        $evidence = new PerformanceEvidence(
            'perf:audit',
            $this->revision($devkit),
            $status,
            $evaluation['blocking'],
            [
                'scope' => $scan['scope'],
                'files_scanned' => $scan['files_scanned'],
                'duration_ms' => $scan['duration_ms'],
                'accepted_by_baseline' => $evaluation['suppressed'],
                'stale_baseline' => $evaluation['stale_baseline'],
                'parse_errors' => $scan['parse_errors'],
            ],
        );

        if (null !== $options['sarif'] && ! DocumentFile::write($options['sarif'], json_encode(PerformanceReport::sarifDocument($evidence, Devkit::version()), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n")) {
            $this->error('Cannot write the SARIF report ' . $options['sarif'] . '.');

            return 2;
        }

        return $options['json'] ? $this->printEvidence($evidence) : $this->summary($evidence, $evaluation['stale_baseline']);
    }

    /**
     * @param list<string> $arguments
     *
     * @return Options|null
     */
    private function options(array $arguments): ?array
    {
        $baseline = $this->option($arguments, 'baseline');
        $sarif = $this->option($arguments, 'sarif');
        $paths = $this->positional($arguments);
        $known = [...$paths, '--json', '--baseline=' . ($baseline ?? ''), '--sarif=' . ($sarif ?? '')];

        return [] === array_diff($arguments, $known) && $this->acceptable($baseline, $sarif)
            ? ['json' => \in_array('--json', $arguments, true), 'baseline' => $baseline, 'sarif' => $sarif, 'paths' => $paths]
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
     * @return array<string, string>
     */
    private function baseline(Devkit $devkit, ?string $file): array
    {
        if (null === $file) {
            return [];
        }

        return PerformancePolicyEngine::loadBaseline(str_starts_with($file, '/') ? $file : $devkit->context()->rootPath($file));
    }

    /**
     * @param list<string> $paths
     *
     * @return Scan
     */
    private function scan(Devkit $devkit, array $paths): array
    {
        $resource = \dirname(__DIR__, 2) . '/resources/quality/perf-audit.php';
        $source = (string) file_get_contents($resource);
        $workspace = $this->privateDirectory($devkit);

        try {
            $result = $devkit->executor()->execute('perf-audit', [
                'php',
                $this->privateFile($workspace, 'perf-audit.php', $source),
                '--root=' . $devkit->context()->projectRoot,
                '--provider-sha256=' . hash('sha256', $source),
                '--provider-version=' . Devkit::version(),
                ...$paths,
            ], true, 900);
        } finally {
            Workspace::remove($workspace);
        }

        if (! \in_array($result->exitCode, [0, 2], true)) {
            throw IncompletePerformanceScanException::executionFailed($result->exitCode);
        }

        $document = $this->document($result->stdout);
        if ([] === $document) {
            $this->refuseUnreportedScan($result, $paths);
        }

        return $this->scanned($document, $result->exitCode);
    }

    /**
     * @param array<string, mixed> $scan
     * @return Scan
     */
    private function scanned(array $scan, int $exitCode): array
    {
        return [
            'scope' => Decoded::stringList($scan['scope'] ?? null) ?? throw IncompletePerformanceScanException::invalidReport($exitCode),
            'files_scanned' => Decoded::int($scan['files_scanned'] ?? null) ?? throw IncompletePerformanceScanException::invalidReport($exitCode),
            'parse_errors' => Decoded::stringList($scan['parse_errors'] ?? null) ?? throw IncompletePerformanceScanException::invalidReport($exitCode),
            'duration_ms' => Decoded::int($scan['duration_ms'] ?? null) ?? throw IncompletePerformanceScanException::invalidReport($exitCode),
            'findings' => array_map(PerformanceFindingReader::read(...), Decoded::arrays($scan['findings'] ?? null)),
        ];
    }

    /** @param list<string> $paths */
    private function refuseUnreportedScan(ToolResult $result, array $paths): never
    {
        $diagnostic = rtrim($result->stderr, "\r\n");
        if ('perf-audit: nikic/php-parser is not installed in .kcode/vendor; run kcode init first.' === $diagnostic) {
            throw InvalidPerformanceScanTargetException::toolchainMissing($result->exitCode);
        }

        // Only translate a documented diagnostic for a path actually passed to the scanner.
        // Do not repeat arbitrary process output in the CLI error.
        foreach ($paths as $path) {
            if ('perf-audit: no such path: ' . $path === $diagnostic) {
                throw InvalidPerformanceScanTargetException::missingPath($result->exitCode, $path);
            }
            if ('perf-audit: outside the project root: ' . $path === $diagnostic) {
                throw InvalidPerformanceScanTargetException::outsideProject($result->exitCode, $path);
            }
        }

        throw IncompletePerformanceScanException::invalidReport($result->exitCode);
    }

    /**
     * The JSON object the scanner printed; empty when it printed something else.
     *
     * @return array<string, mixed>
     */
    private function document(string $json): array
    {
        try {
            return Decoded::map(json_decode($json, true, 8, JSON_THROW_ON_ERROR)) ?? [];
        } catch (JsonException) {
            return [];
        }
    }

    private function headline(PerformanceEvidence $evidence): string
    {
        $metrics = $evidence->metrics;

        return \sprintf(
            'perf:audit %s: %d file(s) in %d ms, %d finding(s), %d accepted by the baseline',
            $evidence->status,
            Decoded::int($metrics['files_scanned'] ?? null) ?? 0,
            Decoded::int($metrics['duration_ms'] ?? null) ?? 0,
            \count($evidence->findings),
            Decoded::int($metrics['accepted_by_baseline'] ?? null) ?? 0,
        );
    }

    /** @param list<string> $stale */
    private function summary(PerformanceEvidence $evidence, array $stale): int
    {
        $this->line($this->headline($evidence));
        foreach ($evidence->findings as $finding) {
            $this->line(\sprintf('  %s:%d %s: %s', $finding->subject, $finding->line, $finding->rule->value, $finding->rule->summary()));
            $this->line('      ' . $finding->rule->remedy());
        }
        foreach ($stale as $key) {
            $this->error('Stale baseline entry, remove it: ' . $key);
        }
        foreach (Decoded::strings($evidence->metrics['parse_errors'] ?? null) as $file) {
            $this->error('Does not parse: ' . $file);
        }

        return $evidence->exitCode();
    }
}
