<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use KaririCode\Devkit\Core\Decoded;
use KaririCode\Devkit\Exception\SemgrepIncompleteScanException;
use KaririCode\Devkit\Exception\SemgrepInvalidReportException;
use KaririCode\Devkit\Exception\SemgrepUnauditableScopeException;
use KaririCode\Devkit\Exception\SemgrepUnsupportedVersionException;
use stdClass;

/**
 * Semgrep scan with the rules shipped with the DevKit. The scope decides the provider: the PHP files of the
 * declared source directories are scanned as `semgrep` with the PHP rules, the configuration files of the
 * project as `semgrep-config` with the configuration rules.
 * Every file is named on the command line: Semgrep then scans it whatever a `.semgrepignore`, a `.gitignore`
 * or its default ignore patterns say. Only rule, location and classification are kept: never the message
 * or the matched code.
 *
 * @internal
 */
final readonly class SemgrepAdapter implements ScanProvider
{
    public const string ID = 'semgrep';
    public const string CONFIGURATION = 'semgrep-config';

    /** Shipped rules; read through PHP so the files can live inside the PHAR. */
    public const string RULES = __DIR__ . '/../../resources/security/semgrep-php.yaml';
    public const string CONFIGURATION_RULES = __DIR__ . '/../../resources/security/semgrep-config.yaml';

    /** Bytes of file names one run may receive, well under the Linux argument limit. */
    private const int MAX_TARGET_BYTES = 1_000_000;

    private const array SEVERITIES = [
        'CRITICAL' => 'critical', 'HIGH' => 'high', 'ERROR' => 'high', 'MEDIUM' => 'medium',
        'WARNING' => 'medium', 'LOW' => 'low', 'INFO' => 'info',
    ];

    /** @param string $workspace Private directory of this run; the rules are copied there for Semgrep to read */
    public function __construct(private string $version, private string $sha256, private SourceScope|ConfigurationScope $scope, private string $workspace, private RuleEngine $engine = RuleEngine::Semgrep)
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
        return $this->engine->value . ($this->scope instanceof ConfigurationScope ? '-config' : '');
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
        [$results, $scanned] = $this->report($result->stdout);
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

    /**
     * The results of a complete report of the pinned version, and the files it lists as scanned.
     *
     * @return array{list<mixed>, array<string, true>}
     */
    private function report(string $stdout): array
    {
        $report = Decoded::object(json_decode($stdout, false, 64, JSON_THROW_ON_ERROR));
        $results = Decoded::array($report->results ?? null);
        $scanned = Decoded::array(Decoded::object($report->paths ?? null)->scanned ?? null);
        if (! $report instanceof \stdClass || ! $this->complete($report) || null === $results || ! array_is_list($results) || null === $scanned) {
            throw SemgrepInvalidReportException::partialFailedOrVersionMismatch();
        }

        return [$results, $this->scanned($scanned)];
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

    /**
     * @param array<mixed> $paths
     * @return array<string, true> The scanned files, as keys
     */
    private function scanned(array $paths): array
    {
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
        $position = $this->position(Decoded::object($object->start ?? null), Decoded::object($object->end ?? null));

        return SecurityFindingReader::read([
            'schema_version' => '1.0', 'provider' => $this->id(), 'provider_version' => $this->version,
            'provider_sha256' => $this->sha256, 'category' => $this->scope instanceof ConfigurationScope ? 'configuration' : 'sast', 'subject_kind' => 'source',
            'subject' => $path, 'line' => $position[0], 'rule' => $rule,
            'occurrence' => \sprintf('%d:%d-%d:%d', ...$position),
            ...$classification,
        ]);
    }

    /** @return non-empty-list<int> Start line, start column, end line and end column of a match */
    private function position(?stdClass $start, ?stdClass $end): array
    {
        if (! $start instanceof stdClass || ! $end instanceof stdClass) {
            throw SemgrepInvalidReportException::unsupportedFinding();
        }
        $position = [];
        foreach ([$start->line ?? null, $start->col ?? null, $end->line ?? null, $end->col ?? null] as $value) {
            if (! \is_int($value) || $value < 1) {
                throw SemgrepInvalidReportException::invalidFindingLocation();
            }
            $position[] = $value;
        }

        return $position;
    }

    /**
     * Severity, confidence and weakness as the rule declares them; Semgrep names no CVE and no CVSS score.
     *
     * @return array{severity: string, confidence: string, cve: null, cwe: ?string, cvss_tenths: null, cvss_vector: null}
     */
    private function classification(?stdClass $extra): array
    {
        if (! $extra instanceof stdClass) {
            throw SemgrepInvalidReportException::unsupportedFinding();
        }
        $metadata = Decoded::object($extra->metadata ?? null);
        $severity = Decoded::string($extra->severity ?? null);

        return [
            'severity' => null === $severity ? 'unknown' : self::SEVERITIES[$severity] ?? 'unknown',
            'confidence' => $this->confidence($metadata->confidence ?? null),
            'cve' => null, 'cwe' => $this->cwe($metadata->cwe ?? null),
            'cvss_tenths' => null, 'cvss_vector' => null,
        ];
    }

    /** Rules grade their confidence as LOW, MEDIUM or HIGH; anything else stays unknown. */
    private function confidence(mixed $declared): string
    {
        return \is_string($declared) && \in_array($declared, ['LOW', 'MEDIUM', 'HIGH'], true) ? strtolower($declared) : 'unknown';
    }

    /** Rules name a CWE as "CWE-89: title", alone or first in a list; anything else stays unclassified. */
    private function cwe(mixed $declared): ?string
    {
        $first = Decoded::string(\is_array($declared) ? ($declared[0] ?? null) : $declared);

        return null !== $first && 1 === preg_match('/\ACWE-[1-9][0-9]{0,8}(?![0-9])/', $first, $match) ? $match[0] : null;
    }
}
