<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Performance;

use InvalidArgumentException;
use JsonException;
use KaririCode\Devkit\Core\Decoded;
use KaririCode\Devkit\Security\DocumentFile;

/**
 * Decides `kcode perf:audit`: a finding of a rule the policy keeps blocks unless the baseline
 * accepts it with a reason. The baseline only shrinks: an entry no finding matches anymore is
 * stale and fails the audit too, so a fixed loop cannot come back unnoticed.
 *
 * @phpstan-type Evaluation array{passed: bool, exit_code: int, blocking: list<PerformanceFinding>, suppressed: int, stale_baseline: list<string>}
 */
final readonly class PerformancePolicyEngine
{
    /**
     * @param list<PerformanceFinding> $findings
     * @param array<string, string>    $baseline Reasons by baseline key
     *
     * @return Evaluation
     */
    public function evaluate(PerformancePolicy $policy, array $findings, array $baseline = []): array
    {
        $blocking = [];
        $used = [];
        foreach (PerformanceFindingSet::normalize($findings) as $finding) {
            if ($policy->isDisabled($finding->rule)) {
                continue;
            }
            if (isset($baseline[$finding->baselineKey()])) {
                $used[$finding->baselineKey()] = true;

                continue;
            }
            $blocking[] = $finding;
        }

        $stale = array_values(array_diff(array_keys($baseline), array_keys($used)));
        sort($stale, SORT_STRING);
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
        if (null === $entries || \in_array('', array_map(trim(...), $entries), true)) {
            throw new InvalidArgumentException('The performance baseline must be a JSON object of finding keys and non-empty reasons.');
        }

        return $entries;
    }
}
