<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Performance;

use KaririCode\Devkit\Tests\Performance\ProofLaneReport;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ProofLaneReportTest extends TestCase
{
    private const array SIZES = ['flagged' => 1000, 'clean' => 8000];

    #[Test]
    public function derivesBothExponentsFromTheExactCounts(): void
    {
        $report = ProofLaneReport::fromRows(self::rows(), ['variant'], self::SIZES);
        self::assertNotNull($report);
        self::assertSame([2.0, 2.0], $report[0]['exponents']);
        self::assertSame([1.0, 1.0], $report[1]['exponents']);
        self::assertTrue(ProofLaneReport::meetsThreshold('flagged', $report[0]['exponents'], 1.8, 1.2));
        self::assertTrue(ProofLaneReport::meetsThreshold('clean', $report[1]['exponents'], 1.8, 1.2));
    }

    #[Test]
    public function roundingDoesNotTurnAThresholdFailureIntoProof(): void
    {
        $rows = self::rows();
        $rows[0]['instructions'] = [1000000, 3481237, 12119011];
        $rows[1]['instructions'] = [1000000, 2298034, 5280960];
        $report = ProofLaneReport::fromRows($rows, ['variant'], self::SIZES);
        self::assertNotNull($report);
        self::assertLessThan(1.8, min($report[0]['exponents']));
        self::assertGreaterThan(1.2, max($report[1]['exponents']));
        self::assertFalse(ProofLaneReport::meetsThreshold('flagged', $report[0]['exponents'], 1.8, 1.2));
        self::assertFalse(ProofLaneReport::meetsThreshold('clean', $report[1]['exponents'], 1.8, 1.2));
    }

    #[Test]
    public function bothDoublingsMustMeetTheInclusiveThreshold(): void
    {
        self::assertTrue(ProofLaneReport::meetsThreshold('flagged', [1.8, 1.8], 1.8, 1.2));
        self::assertTrue(ProofLaneReport::meetsThreshold('clean', [1.2, 1.2], 1.8, 1.2));
        self::assertFalse(ProofLaneReport::meetsThreshold('flagged', [1.7999, 2.0], 1.8, 1.2));
        self::assertFalse(ProofLaneReport::meetsThreshold('clean', [1.0, 1.2001], 1.8, 1.2));
    }

    #[Test]
    public function aSecondVariantMustBePresentExactlyOnce(): void
    {
        $rows = self::rows();
        $other = array_map(static fn(array $row): array => array_replace($row, ['variant' => 'other']), $rows);
        self::assertNotNull(ProofLaneReport::fromRows([...$rows, ...$other], ['variant', 'other'], self::SIZES));
        self::assertNull(ProofLaneReport::fromRows([...$rows, ...$rows], ['variant', 'other'], self::SIZES));
        self::assertNull(ProofLaneReport::fromRows($rows, ['variant', 'other'], self::SIZES));
    }

    #[Test]
    #[DataProvider('invalidRows')]
    public function refusesIncompleteOrInconsistentMeasurements(mixed $rows): void
    {
        self::assertNull(ProofLaneReport::fromRows($rows, ['variant'], self::SIZES));
    }

    public static function invalidRows(): iterable
    {
        yield 'null' => [null];
        yield 'empty' => [[]];
        $rows = self::rows();
        yield 'missing clean form' => [[$rows[0]]];
        yield 'extra row' => [[...$rows, $rows[0]]];
        yield 'duplicate form' => [[$rows[0], $rows[0]]];
        yield 'wrong order' => [[...array_reverse($rows)]];
        yield 'wrong variant' => [[array_replace($rows[0], ['variant' => 'unknown']), $rows[1]]];
        yield 'wrong form' => [[array_replace($rows[0], ['form' => 'unknown']), $rows[1]]];
        yield 'wrong size' => [[array_replace($rows[0], ['sizes' => [1000, 2000, 4001]]), $rows[1]]];
        yield 'wrong type of size' => [[array_replace($rows[0], ['sizes' => ['1000', 2000, 4000]]), $rows[1]]];
        yield 'numeric string count' => [[array_replace($rows[0], ['instructions' => ['1000000', 4000000, 16000000]]), $rows[1]]];
        yield 'floating count' => [[array_replace($rows[0], ['instructions' => [1000000.0, 4000000, 16000000]]), $rows[1]]];
        yield 'zero count' => [[array_replace($rows[0], ['instructions' => [0, 4000000, 16000000]]), $rows[1]]];
        yield 'negative count' => [[array_replace($rows[0], ['instructions' => [-1, 4000000, 16000000]]), $rows[1]]];
        yield 'short count list' => [[array_replace($rows[0], ['instructions' => [1000000, 4000000]]), $rows[1]]];
        yield 'asserted exponent' => [[array_replace($rows[0], ['exponents' => [2, 2]]), $rows[1]]];
        yield 'missing instructions' => [[array_diff_key($rows[0], ['instructions' => true]), $rows[1]]];
        yield 'non-list' => [['flagged' => $rows[0], 'clean' => $rows[1]]];
    }

    private static function rows(): array
    {
        return [
            ['variant' => 'variant', 'form' => 'flagged', 'sizes' => [1000, 2000, 4000], 'instructions' => [1000000, 4000000, 16000000]],
            ['variant' => 'variant', 'form' => 'clean', 'sizes' => [8000, 16000, 32000], 'instructions' => [1000000, 2000000, 4000000]],
        ];
    }
}
