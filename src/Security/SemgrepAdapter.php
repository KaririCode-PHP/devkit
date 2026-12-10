<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Security;

use InvalidArgumentException;
use stdClass;

/**
 * Semgrep scan with the rules shipped with the DevKit. The scope decides the provider: the PHP files of the
 * declared source directories are scanned as `semgrep` with the PHP rules, the configuration files of the
 * project as `semgrep-config` with the configuration rules.
 * Every file is named on the command line: Semgrep then scans it whatever a `.semgrepignore`, a `.gitignore`
 * or its default ignore patterns say. Only rule, location and classification are kept: never the message
 * or the matched code.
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
    public function __construct(private string $version, private string $sha256, private SourceScope|ConfigurationScope $scope, private string $workspace)
    {
        if (! self::supports($version)) {
            throw new InvalidArgumentException('Unsupported Semgrep version.');
        }
    }

    /**
     * Stable 1.x releases from 1.188.0, the release the rules and the report contract were validated with.
     * An older parser does not read current PHP syntax: 1.100.0 stops at a typed class constant.
     */
    public static function supports(string $version): bool
    {
        return 1 === preg_match('/\A1\.[0-9]{1,4}\.[0-9]{1,4}\z/', $version) && version_compare($version, '1.188.0', '>=');
    }

    #[\Override]
    public function id(): string
    {
        return $this->scope instanceof ConfigurationScope ? self::CONFIGURATION : self::ID;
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
            throw new InvalidArgumentException('The scope cannot be scanned reliably.');
        }

        return [
            'scan', '--json', '--quiet', '--error', '--metrics=off', '--disable-version-check', '--no-rewrite-rule-ids',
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
            throw new InvalidArgumentException('Semgrep did not produce an admissible result.');
        }
        [$results, $scanned] = $this->report($result->stdout);
        $scope = array_flip($this->scope->files());
        // Semgrep can drop a file without an error: every file in scope must be listed as scanned.
        if ([] === $scope || [] !== array_diff_key($scope, $scanned) || (0 === $result->exitCode) !== ([] === $results)) {
            throw new InvalidArgumentException('Semgrep did not scan every file in scope, or its exit status contradicts its report.');
        }
        $findings = [];
        foreach ($results as $match) {
            $findings[] = $this->finding($match, $scope);
        }

        return FindingSet::normalize($findings);
    }

    /**
     * The results of a complete report of the pinned version, and the files it lists as scanned.
     *
     * @return array{list<mixed>, array<string, true>}
     */
    private function report(string $stdout): array
    {
        $report = json_decode($stdout, false, 64, JSON_THROW_ON_ERROR);
        if (! $report instanceof stdClass || ! $this->complete($report)
            || ! \is_array($report->results ?? null) || ! array_is_list($report->results)
            || ! ($report->paths ?? null) instanceof stdClass || ! \is_array($report->paths->scanned ?? null)) {
            throw new InvalidArgumentException('Semgrep report is partial, failed or from another version.');
        }

        return [$report->results, $this->scanned($report->paths->scanned)];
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
        $scanned = [];
        foreach ($paths as $path) {
            if (! \is_string($path)) {
                throw new InvalidArgumentException('Invalid Semgrep scanned path.');
            }
            $scanned[$path] = true;
        }

        return $scanned;
    }

    /** @param array<string, int> $scope */
    private function finding(mixed $match, array $scope): SecurityFinding
    {
        if (! $match instanceof stdClass || ! $this->identified($match, $scope)
            || ! ($match->start ?? null) instanceof stdClass || ! ($match->end ?? null) instanceof stdClass || ! ($match->extra ?? null) instanceof stdClass) {
            throw new InvalidArgumentException('Unsupported Semgrep finding.');
        }
        $position = $this->position($match->start, $match->end);

        return SecurityFinding::fromArray([
            'schema_version' => '1.0', 'provider' => $this->id(), 'provider_version' => $this->version,
            'provider_sha256' => $this->sha256, 'category' => $this->scope instanceof ConfigurationScope ? 'configuration' : 'sast', 'subject_kind' => 'source',
            'subject' => $match->path, 'line' => $position[0], 'rule' => $match->check_id,
            'occurrence' => \sprintf('%d:%d-%d:%d', ...$position),
            ...$this->classification($match->extra),
        ]);
    }

    /**
     * Whether a match names its rule and a file of the scope.
     *
     * @param array<string, int> $scope
     */
    private function identified(stdClass $match, array $scope): bool
    {
        return \is_string($match->check_id ?? null) && \is_string($match->path ?? null) && isset($scope[$match->path]);
    }

    /** @return non-empty-list<int> Start line, start column, end line and end column of a match */
    private function position(stdClass $start, stdClass $end): array
    {
        $position = [];
        foreach ([$start->line ?? null, $start->col ?? null, $end->line ?? null, $end->col ?? null] as $value) {
            if (! \is_int($value) || $value < 1) {
                throw new InvalidArgumentException('Invalid Semgrep finding location.');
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
    private function classification(stdClass $extra): array
    {
        $metadata = $extra->metadata ?? null;
        $severity = $extra->severity ?? null;

        return [
            'severity' => \is_string($severity) ? (self::SEVERITIES[$severity] ?? 'unknown') : 'unknown',
            'confidence' => $this->confidence($metadata instanceof stdClass ? ($metadata->confidence ?? null) : null),
            'cve' => null, 'cwe' => $this->cwe($metadata instanceof stdClass ? ($metadata->cwe ?? null) : null),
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
        $first = \is_array($declared) ? ($declared[0] ?? null) : $declared;

        return \is_string($first) && 1 === preg_match('/\ACWE-[1-9][0-9]{0,8}(?![0-9])/', $first, $match) ? $match[0] : null;
    }
}
