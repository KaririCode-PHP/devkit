<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Performance;

use KaririCode\Devkit\Performance\CachegrindSummary;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(CachegrindSummary::class)]
final class CachegrindSummaryTest extends TestCase
{
    #[Test]
    #[DataProvider('transcripts')]
    public function onlyAcceptsAnUnambiguousInstructionCount(string $stderr, ?int $expected): void
    {
        self::assertSame($expected, CachegrindSummary::instructions($stderr));
    }

    /** @return iterable<string, array{string, int|null}> */
    public static function transcripts(): iterable
    {
        $header = "==7== Cachegrind, a high-precision tracing profiler\n";
        $summary = "==7== I   refs:      41,557,797\n";
        yield 'grouped' => [$header . $summary, 41557797];
        yield 'ungrouped' => [$header . "==7== I refs: 1234\n", 1234];
        yield 'CRLF' => [str_replace("\n", "\r\n", $header . $summary), 41557797];
        yield 'older header' => ["==7== Cachegrind, a cache and branch-prediction profiler\n" . $summary, 41557797];
        yield 'maximum' => [$header . '==7== I refs: ' . PHP_INT_MAX, PHP_INT_MAX];
        yield 'missing header' => [$summary, null];
        yield 'missing summary' => [$header, null];
        yield 'duplicate header' => [$header . $header . $summary, null];
        yield 'duplicate summary' => [$header . $summary . $summary, null];
        yield 'different summary PID' => [$header . "==8== I refs: 42\n", null];
        yield 'summary before header' => [$summary . $header, null];
        yield 'unprefixed summary' => [$header . "I refs: 42\n", null];
        yield 'malformed duplicate' => [$header . $summary . "==7== I refs: bad\n", null];
        yield 'zero' => [$header . "==7== I refs: 0\n", null];
        yield 'bad grouping' => [$header . "==7== I refs: 1,23,4\n", null];
        yield 'trailing comma' => [$header . "==7== I refs: 123,\n", null];
        yield 'decimal' => [$header . "==7== I refs: 123.4\n", null];
        yield 'exponent' => [$header . "==7== I refs: 1e4\n", null];
        yield 'sign' => [$header . "==7== I refs: +123\n", null];
        yield 'trailing material' => [$header . "==7== I refs: 123 instructions\n", null];
        yield 'overflow' => [$header . '==7== I refs: ' . PHP_INT_MAX . '0', null];
        yield 'leading zero' => [$header . "==7== I refs: 0123\n", null];
    }
}
