<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Performance;

use KaririCode\Devkit\Tests\Performance\ProofScanReport;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use stdClass;

final class ProofScanReportTest extends TestCase
{
    private const string SUBJECT = 'tests/Fixtures/performance/KC-PERF-001/flagged.php';
    private const string RULE = 'KC-PERF-001';
    private const string DIGEST = '0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef';

    #[Test]
    public function acceptsExactlyTheExpectedPositionsInAnyOrder(): void
    {
        $report = self::report();
        self::assertTrue(self::acceptsReport($report));
        $report->findings = array_reverse($report->findings);
        self::assertTrue(self::acceptsReport($report));
        $report->findings = [];
        self::assertTrue(ProofScanReport::matches($report, self::SUBJECT, self::RULE, self::DIGEST, []));
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('invalidReports')]
    public function refusesInvalidOrIncompleteReports(mixed $report): void
    {
        self::assertFalse(self::acceptsReport($report));
    }

    public static function invalidReports(): iterable
    {
        yield 'no report' => [null];
        yield 'array instead of object' => [(array) self::report()];
        foreach ([
            'scope' => ['unexpected.php'],
            'files_scanned' => 2,
            'parse_errors' => ['invalid.php'],
            'duration_ms' => -1,
            'findings' => new stdClass(),
        ] as $field => $value) {
            $report = self::report();
            $report->{$field} = $value;
            yield 'invalid ' . $field => [$report];
            $report = self::report();
            unset($report->{$field});
            yield 'missing ' . $field => [$report];
        }
        foreach ([
            'schema_version' => '2.0',
            'provider' => 'other',
            'provider_version' => 'unknown',
            'provider_sha256' => str_repeat('0', 64),
            'subject' => 'unrelated.php',
            'rule' => 'KC-PERF-002',
            'line' => 30, // duplicate, same count
            'occurrence' => 2,
        ] as $field => $value) {
            $report = self::report();
            $report->findings[2]->{$field} = $value;
            yield 'invalid finding ' . $field => [$report];
            $report = self::report();
            unset($report->findings[2]->{$field});
            yield 'missing finding ' . $field => [$report];
        }
        foreach (['38', 38.0, -1, 1] as $line) {
            $report = self::report();
            $report->findings[2]->line = $line;
            yield 'invalid line ' . get_debug_type($line) . ':' . $line => [$report];
        }
        $report = self::report();
        array_pop($report->findings);
        yield 'omitted finding' => [$report];
        $report = self::report();
        $report->findings[] = $report->findings[0];
        yield 'extra finding' => [$report];
        $report = self::report();
        $report->findings[2] = null;
        yield 'malformed finding' => [$report];
    }

    private static function acceptsReport(mixed $report): bool
    {
        return ProofScanReport::matches($report, self::SUBJECT, self::RULE, self::DIGEST, [19, 30, 38]);
    }

    private static function report(): stdClass
    {
        return (object) [
            'scope' => [self::SUBJECT],
            'files_scanned' => 1,
            'parse_errors' => [],
            'duration_ms' => 12,
            'findings' => array_map(static fn(int $line): stdClass => (object) [
                'schema_version' => '1.0',
                'provider' => 'devkit-perf-audit',
                'provider_version' => 'dev',
                'provider_sha256' => self::DIGEST,
                'subject' => self::SUBJECT,
                'rule' => self::RULE,
                'line' => $line,
                'occurrence' => 1,
            ], [19, 30, 38]),
        ];
    }
}
