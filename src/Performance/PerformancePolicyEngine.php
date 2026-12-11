<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Performance;

use InvalidArgumentException;
use JsonException;
use KaririCode\Devkit\Core\Decoded;
use KaririCode\Devkit\Security\DocumentFile;

/**
 * Decides `kcode perf:audit`: a finding of a rule the policy keeps blocks unless the baseline
 * accepts it with a reason. The baseline only shrinks: an entry of a file the run judged that no
 * finding matches anymore is stale and fails the audit too, so a fixed loop cannot come back
 * unnoticed. A finding of a disabled rule blocks nothing, and the entry that accepts it stays.
 *
 * @phpstan-type Evaluation array{passed: bool, exit_code: int, blocking: list<PerformanceFinding>, suppressed: int, stale_baseline: list<string>}
 */
final readonly class PerformancePolicyEngine
{
    /** A baseline key: rule, file, line and occurrence; the file is the first group. */
    public const string KEY = '/\AKC-PERF-\d{3}:(.+):[1-9]\d*:[1-9]\d*\z/s';

    /**
     * @param list<PerformanceFinding> $findings
     * @param array<string, string>    $baseline Reasons by baseline key
     * @param AuditScope|null          $scope    The files the run judged; every file when null
     *
     * @return Evaluation
     */
    public function evaluate(PerformancePolicy $policy, array $findings, array $baseline = [], ?AuditScope $scope = null): array
    {
        $blocking = [];
        $used = [];
        foreach (PerformanceFindingSet::normalize($findings) as $finding) {
            $key = $finding->baselineKey();
            if (isset($baseline[$key])) {
                $used[$key] = true;
            } elseif (! $policy->isDisabled($finding->rule)) {
                $blocking[] = $finding;
            }
        }

        $stale = $this->stale($baseline, $used, $scope);
        $passed = [] === $blocking && [] === $stale;

        return ['passed' => $passed, 'exit_code' => $passed ? 0 : 1, 'blocking' => $blocking, 'suppressed' => \count($used), 'stale_baseline' => $stale];
    }

    /**
     * A baseline file: a JSON object of baseline keys and the reason each finding is accepted.
     *
     * @return array<string, string>
     */
    public static function loadBaseline(string $path): array
    {
        $raw = DocumentFile::read($path, 1_048_576) ?? throw new InvalidArgumentException('Cannot read the performance baseline ' . $path . ' (at most 1 MiB).');

        try {
            $entries = Decoded::stringMap(json_decode($raw, true, 4, JSON_THROW_ON_ERROR));
        } catch (JsonException) {
            $entries = null;
        }
        if (null === $entries || \in_array('', array_map(trim(...), $entries), true) || [] !== preg_grep(self::KEY, array_keys($entries), PREG_GREP_INVERT)) {
            throw new InvalidArgumentException('The performance baseline must be a JSON object of finding keys (rule:file:line:occurrence) and non-empty reasons.');
        }

        return $entries;
    }

    /**
     * The entries no finding matched, of the files the run judged.
     *
     * @param array<string, string> $baseline
     * @param array<string, true>   $used
     *
     * @return list<string>
     */
    private function stale(array $baseline, array $used, ?AuditScope $scope): array
    {
        $stale = [];
        foreach (array_keys(array_diff_key($baseline, $used)) as $key) {
            if (! $scope instanceof AuditScope || $scope->judges($key)) {
                $stale[] = $key;
            }
        }
        sort($stale, SORT_STRING);

        return $stale;
    }
}
