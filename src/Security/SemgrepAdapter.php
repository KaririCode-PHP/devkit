<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use KaririCode\Devkit\Core\Decoded;
use KaririCode\Devkit\Exception\SemgrepIncompleteScanException;
use KaririCode\Devkit\Exception\SemgrepInvalidReportException;
use KaririCode\Devkit\Exception\SemgrepUnauditableScopeException;
use KaririCode\Devkit\Exception\SemgrepUnsupportedVersionException;
use KaririCode\Devkit\ValueObject\Sha256;
use stdClass;

/**
 * Runs Semgrep or OpenGrep with the rules shipped with the DevKit, and reads the report into findings. The scope
 * decides the rules: the PHP files of the declared source directories are scanned with the PHP rules, the configuration
 * files of the project with the configuration rules. The engine and the scope together are the provider, such as
 * `semgrep` and `opengrep-config`.
 *
 * Every file is named on the command line: Semgrep then scans it whatever a `.semgrepignore`, a `.gitignore` or its
 * default ignore patterns say. Only rule, location and classification are kept: never the message or the matched code.
 *
 * @internal
 */
final readonly class SemgrepAdapter implements ScanProvider
{
    public const string ID = 'semgrep';
    public const string CONFIGURATION = 'semgrep-config';
    public const string OPENGREP = 'opengrep';
    public const string OPENGREP_CONFIGURATION = 'opengrep-config';

    /** Shipped rules; read through PHP so the files can live inside the PHAR. */
    public const string RULES = __DIR__ . '/../../resources/security/semgrep-php.yaml';
    public const string CONFIGURATION_RULES = __DIR__ . '/../../resources/security/semgrep-config.yaml';

    /** Bytes of file names one run may receive, well under the Linux argument limit. */
    private const int MAX_TARGET_BYTES = 1_000_000;

    /** The deepest nesting that is decoded. */
    private const int MAX_DEPTH = 64;

    /** @param string $workspace Private directory of this run; the rules are copied there for Semgrep to read */
    public function __construct(private string $version, private Sha256 $sha256, private SourceScope|ConfigurationScope $scope, private string $workspace, private RuleEngine $engine = RuleEngine::Semgrep)
    {
        if (! $engine->supports($version)) {
            throw SemgrepUnsupportedVersionException::unsupported();
        }
    }

    /**
     * Stable 1.x releases from 1.188.0, the release the rules and the report contract were validated with.
     * An older parser does not read current PHP syntax: 1.100.0 stops at a typed class constant.
     */
    public static function supports(string $version): bool
    {
        return RuleEngine::Semgrep->supports($version);
    }

    #[\Override]
    public function id(): string
    {
        $configuration = $this->scope instanceof ConfigurationScope;

        return match ($this->engine) {
            RuleEngine::Semgrep => $configuration ? self::CONFIGURATION : self::ID,
            RuleEngine::OpenGrep => $configuration ? self::OPENGREP_CONFIGURATION : self::OPENGREP,
        };
    }

    #[\Override]
    public function refusal(): ?string
    {
        $refusal = $this->scope->refusal();
        $files = $this->scope->files();
        if (null !== $refusal || array_sum(array_map(strlen(...), $files)) + \count($files) <= self::MAX_TARGET_BYTES) {
            return $refusal;
        }

        return $this->scope instanceof ConfigurationScope
            ? 'The project holds more configuration files than one Semgrep run can be given.'
            : 'The declared source directories hold more PHP files than one Semgrep run can be given.';
    }

    #[\Override]
    public function arguments(): array
    {
        $shipped = $this->scope instanceof ConfigurationScope ? self::CONFIGURATION_RULES : self::RULES;
        $rules = $this->workspace . '/' . basename($shipped);
        if (null !== $this->refusal() || ! @copy($shipped, $rules)) {
            throw SemgrepUnauditableScopeException::targetRefused();
        }

        return [
            'scan', '--json', '--quiet', '--error', ...$this->engine->extraArguments(), '--no-rewrite-rule-ids',
            // No `nosemgrep` comment, ignore file or size limit may take a file or a finding out of the result.
            '--disable-nosem', '--no-git-ignore', '--max-target-bytes=0',
            // A configuration file is known by its name, not by an extension: each rule states the names it reads.
            ...($this->scope instanceof ConfigurationScope ? ['--scan-unknown-extensions'] : []),
            '--config=' . $rules, ...$this->scope->files(),
        ];
    }

    #[\Override]
    public function normalize(BoundedResult $result): array
    {
        // Semgrep exits 0 without findings and, with --error, 1 with findings; every other status is a failure.
        if (ExecutionOutcome::Completed !== $result->outcome || ! \in_array($result->exitCode, [0, 1], true) || '' !== trim($result->stderr)) {
            throw SemgrepIncompleteScanException::processDidNotComplete();
        }
        $report = $this->report($result->stdout);
        $results = $this->results($report);
        $scanned = $this->scanned($report);
        $scope = array_flip($this->scope->files());
        // Semgrep can drop a file without an error: every file in scope must be listed as scanned.
        if ([] === $scope || [] !== array_diff_key($scope, $scanned) || ! $this->consistent($results, $scope, $scanned, $result->exitCode)) {
            throw SemgrepInvalidReportException::invalidScopeOrExitCode();
        }

        return FindingSet::normalize(array_map(fn(mixed $match): SecurityFinding => $this->finding($match, $scope), $results));
    }

    /**
     * @param list<mixed> $results
     * @param array<string, int> $scope
     * @param array<string, true> $scanned
     */
    private function consistent(array $results, array $scope, array $scanned, int $exit): bool
    {
        if (RuleEngine::Semgrep === $this->engine) {
            return (0 === $exit) === ([] === $results);
        }

        return [] === array_diff_key($scanned, $scope) && (0 === $exit) === ! $this->hasUnignoredFinding($results);
    }

    /** @param list<mixed> $results */
    private function hasUnignoredFinding(array $results): bool
    {
        $found = false;
        for ($index = 0, $count = \count($results); $index < $count; ++$index) {
            $extra = Decoded::object(Decoded::object($results[$index])->extra ?? null);
            $ignored = Decoded::bool($extra->is_ignored ?? null);
            if (null === $ignored) {
                throw SemgrepInvalidReportException::unsupportedFinding();
            }
            $found = $found || ! $ignored;
        }

        return $found;
    }

    /** The decoded report, once it is a complete one of the pinned version. */
    private function report(string $stdout): stdClass
    {
        $report = Decoded::object(json_decode($stdout, false, self::MAX_DEPTH, JSON_THROW_ON_ERROR));

        return $report instanceof stdClass && $this->complete($report) ? $report : throw SemgrepInvalidReportException::partialFailedOrVersionMismatch();
    }

    /** @return list<mixed> The matches the report lists, not read yet */
    private function results(stdClass $report): array
    {
        $results = Decoded::array($report->results ?? null);

        return null !== $results && array_is_list($results) ? $results : throw SemgrepInvalidReportException::partialFailedOrVersionMismatch();
    }

    /**
     * Whether the pinned version made the report, without an error and without skipping a rule. A report that
     * leaves out the list of skipped rules skipped none; a list that is there has to be empty, and null is no list.
     */
    private function complete(stdClass $report): bool
    {
        return ($report->version ?? null) === $this->version && [] === ($report->errors ?? null)
            && (! property_exists($report, 'skipped_rules') || [] === $report->skipped_rules);
    }

    /** @return array<string, true> The files the report lists as scanned, as keys */
    private function scanned(stdClass $report): array
    {
        $paths = Decoded::array(Decoded::object($report->paths ?? null)->scanned ?? null) ?? throw SemgrepInvalidReportException::partialFailedOrVersionMismatch();
        $scanned = Decoded::strings($paths);
        if (\count($scanned) !== \count($paths) || (RuleEngine::OpenGrep === $this->engine && \count(array_unique($scanned)) !== \count($scanned))) {
            throw SemgrepInvalidReportException::invalidScannedPath();
        }

        return array_fill_keys($scanned, true);
    }

    /** @param array<string, int> $scope */
    private function finding(mixed $match, array $scope): SecurityFinding
    {
        $object = Decoded::object($match);
        $rule = Decoded::string($object->check_id ?? null);
        $path = Decoded::string($object->path ?? null);
        // A match names its rule and a file of the scope.
        if (null === $rule || null === $path || ! isset($scope[$path])) {
            throw SemgrepInvalidReportException::unsupportedFinding();
        }
        $classification = $this->classification(Decoded::object($object->extra ?? null));
        $span = $this->span(Decoded::object($object->start ?? null), Decoded::object($object->end ?? null));

        return new SecurityFinding(
            provider: $this->id(),
            providerVersion: $this->version,
            providerSha256: $this->sha256,
            category: $this->scope instanceof ConfigurationScope ? FindingCategory::Configuration : FindingCategory::Sast,
            subjectKind: SubjectKind::Source,
            subject: $path,
            line: $span->startLine,
            rule: $rule,
            occurrence: $span->text(),
            classification: $classification,
        );
    }

    private function span(?stdClass $start, ?stdClass $end): SourceSpan
    {
        if (! $start instanceof stdClass || ! $end instanceof stdClass) {
            throw SemgrepInvalidReportException::unsupportedFinding();
        }

        return new SourceSpan(
            startLine: $this->coordinate($start->line ?? null),
            startColumn: $this->coordinate($start->col ?? null),
            endLine: $this->coordinate($end->line ?? null),
            endColumn: $this->coordinate($end->col ?? null),
        );
    }

    /** A line or a column; Semgrep counts both from one. */
    private function coordinate(mixed $value): int
    {
        return \is_int($value) && $value >= 1 ? $value : throw SemgrepInvalidReportException::invalidFindingLocation();
    }

    /** Severity, confidence and weakness as the rule declares them; Semgrep names no CVE and no CVSS score. */
    private function classification(?stdClass $extra): FindingClassification
    {
        if (! $extra instanceof stdClass) {
            throw SemgrepInvalidReportException::unsupportedFinding();
        }
        $metadata = Decoded::object($extra->metadata ?? null);

        return new FindingClassification(
            $this->severity($extra->severity ?? null),
            $this->confidence($metadata->confidence ?? null),
            cwe: $this->cwe($metadata->cwe ?? null),
        );
    }

    /** Rules grade their severity in one of two scales; anything else stays unknown. */
    private function severity(mixed $declared): Severity
    {
        return match ($declared) {
            'CRITICAL' => Severity::Critical,
            'HIGH', 'ERROR' => Severity::High,
            'MEDIUM', 'WARNING' => Severity::Medium,
            'LOW' => Severity::Low,
            'INFO' => Severity::Info,
            default => Severity::Unknown,
        };
    }

    /** Rules grade their confidence as LOW, MEDIUM or HIGH; anything else stays unknown. */
    private function confidence(mixed $declared): Confidence
    {
        return match ($declared) {
            'LOW' => Confidence::Low,
            'MEDIUM' => Confidence::Medium,
            'HIGH' => Confidence::High,
            default => Confidence::Unknown,
        };
    }

    /** Rules name a CWE as "CWE-89: title", alone or first in a list; anything else stays unclassified. */
    private function cwe(mixed $declared): ?string
    {
        $first = Decoded::string(\is_array($declared) ? ($declared[0] ?? null) : $declared);

        return null !== $first && 1 === preg_match('/\ACWE-[1-9][0-9]{0,8}(?![0-9])/', $first, $match) ? $match[0] : null;
    }
}
