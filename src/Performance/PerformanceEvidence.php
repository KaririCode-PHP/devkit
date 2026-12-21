<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Performance;

use KaririCode\Devkit\Exception\InvalidPerformanceEvidenceException;

/**
 * The JSON evidence of a performance command (schema 1.0): the command, the revision it checked, the
 * outcome, the findings in canonical order and the command's metrics, sealed by the SHA-256 of the
 * rest of the document. `kcode perf:audit` also exports its findings as SARIF 2.1.0.
 */
final readonly class PerformanceEvidence
{
    private const array COMMANDS = ['perf:audit', 'perf:cachegrind'];

    private const array STATUSES = ['passed' => 0, 'failed' => 1, 'incomplete' => 2];

    /**
     * @param string                   $revision The commit checked: 40 hexadecimal digits, zeros when unknown
     * @param list<PerformanceFinding> $findings Written in canonical order, without repeats
     * @param array<string, mixed>     $metrics
     */
    public function __construct(
        public string $command,
        public string $revision,
        public string $status,
        public array $findings,
        public array $metrics,
    ) {
        if (! \in_array($command, self::COMMANDS, true) || 1 !== preg_match('/\A[0-9a-f]{40}\z/', $revision) || ! isset(self::STATUSES[$status])) {
            throw InvalidPerformanceEvidenceException::invalidHeader();
        }
    }

    /** 0 passed, 1 failed, 2 incomplete. */
    public function exitCode(): int
    {
        return self::STATUSES[$this->status];
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        $findings = PerformanceFindingSet::normalize($this->findings);
        $body = [
            'schema_version' => '1.0',
            'command' => $this->command,
            'revision' => $this->revision,
            'php_version' => \PHP_VERSION,
            'status' => $this->status,
            'exit_code' => $this->exitCode(),
            'findings_count' => \count($findings),
            'findings' => array_map(static fn(PerformanceFinding $finding): array => $finding->toArray(), $findings),
            'metrics' => $this->metrics,
        ];
        $body['evidence_sha256'] = hash('sha256', json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));

        return $body;
    }

    /**
     * The findings as SARIF 2.1.0, with the summary and the remedy of each rule.
     *
     * @return array<string, mixed>
     */
    public function toSarif(string $toolVersion): array
    {
        $rules = array_map(static fn(PerformanceRule $rule): array => [
            'id' => $rule->value,
            'shortDescription' => ['text' => $rule->summary()],
            'help' => ['text' => $rule->remedy()],
        ], PerformanceRule::cases());

        $results = array_map(static fn(PerformanceFinding $finding): array => [
            'ruleId' => $finding->rule->value,
            'level' => 'error',
            'message' => ['text' => $finding->rule->summary() . '. ' . $finding->rule->remedy()],
            'partialFingerprints' => ['kcodePerformanceFinding/v1' => $finding->fingerprint()],
            'locations' => [['physicalLocation' => [
                'artifactLocation' => ['uri' => $finding->uri()],
                'region' => ['startLine' => $finding->line],
            ]]],
        ], PerformanceFindingSet::normalize($this->findings));

        return [
            '$schema' => 'https://json.schemastore.org/sarif-2.1.0.json',
            'version' => '2.1.0',
            'runs' => [[
                'tool' => ['driver' => ['name' => 'kcode perf:audit', 'version' => $toolVersion, 'informationUri' => 'https://github.com/KaririCode-PHP/devkit', 'rules' => $rules]],
                'results' => $results,
            ]],
        ];
    }
}
