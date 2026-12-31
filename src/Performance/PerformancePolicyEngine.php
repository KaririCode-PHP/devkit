<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Performance;

use JsonException;
use KaririCode\Devkit\Core\Decoded;
use KaririCode\Devkit\Exception\InvalidPerformanceBaselineException;
use KaririCode\Devkit\Security\DocumentFile;

/**
 * Decides `kcode perf:audit`: a finding of a rule the policy keeps blocks unless the baseline
 * accepts it with a reason. The baseline only shrinks: an entry of a file the run judged that no
 * finding matches anymore is stale and fails the audit too, so a fixed loop cannot come back
 * unnoticed. A finding of a disabled rule blocks nothing, and the entry that accepts it stays.
 *
 * @internal
 */
final readonly class PerformancePolicyEngine
{
    /** The largest baseline file that is read: 1 MiB. */
    private const int BASELINE_BYTES = 1_048_576;

    /** The deepest nesting that is decoded. */
    private const int MAX_DEPTH = 4;

    /**
     * @param list<PerformanceFinding>       $findings
     * @param array<string, AcceptedFinding> $baseline By baseline key
     * @param AuditScope|null                $scope    The files the run judged; every file when null
     */
    public function evaluate(PerformancePolicy $policy, array $findings, array $baseline = [], ?AuditScope $scope = null): AuditEvaluation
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

        return new AuditEvaluation($blocking, \count($used), $this->stale($baseline, $used, $scope));
    }

    /**
     * A baseline file: a JSON object of baseline keys and the reason each finding is accepted.
     *
     * @return array<string, AcceptedFinding> By baseline key
     */
    public static function loadBaseline(string $path): array
    {
        $raw = DocumentFile::read($path, self::BASELINE_BYTES) ?? throw InvalidPerformanceBaselineException::unreadable($path);

        try {
            $entries = Decoded::stringMap(json_decode($raw, true, self::MAX_DEPTH, JSON_THROW_ON_ERROR)) ?? throw InvalidPerformanceBaselineException::invalidDocument();
        } catch (JsonException $exception) {
            throw InvalidPerformanceBaselineException::invalidDocument($exception);
        }
        $baseline = [];
        foreach ($entries as $key => $reason) {
            $baseline[$key] = AcceptedFinding::tryFrom($key, $reason) ?? throw InvalidPerformanceBaselineException::invalidDocument();
        }

        return $baseline;
    }

    /**
     * The entries no finding matched, of the files the run judged.
     *
     * @param array<string, AcceptedFinding> $baseline
     * @param array<string, true>            $used
     *
     * @return list<string>
     */
    private function stale(array $baseline, array $used, ?AuditScope $scope): array
    {
        $stale = [];
        foreach (array_diff_key($baseline, $used) as $entry) {
            if (! $scope instanceof AuditScope || $scope->judges($entry->subject)) {
                $stale[] = $entry->key;
            }
        }
        sort($stale, SORT_STRING);

        return $stale;
    }
}
