<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Performance;

use KaririCode\Devkit\Performance\CachegrindLog;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(CachegrindLog::class)]
final class CachegrindLogTest extends TestCase
{
    #[Test]
    #[DataProvider('logs')]
    public function countsOnlyAnUnambiguousCompleteSummary(string $log, ?int $instructions): void
    {
        self::assertSame($instructions, CachegrindLog::instructions($log));
    }

    /** @return iterable<string, array{string, int|null}> */
    public static function logs(): iterable
    {
        yield 'plain' => ["==123== I   refs:      123456789\n", 123456789];
        yield 'grouped' => ["==123== Cachegrind\n==123== I   refs:      123,456,789\n", 123456789];
        yield 'largest' => ['==1== I refs: ' . PHP_INT_MAX . "\n", PHP_INT_MAX];
        yield 'duplicate' => ["==1== I refs: 12\n==1== I refs: 12\n", null];
        yield 'child' => ["==1== I refs: 12\n==2== I refs: 13\n", null];
        yield 'malformed second' => ["==1== I refs: 12\n==2== I refs: 13bad\n", null];
        yield 'truncated' => ['==1== I refs: 1234', null];
        yield 'unprefixed' => ["I refs: 1234\n", null];
        yield 'malformed group' => ["==1== I refs: 1,23,456\n", null];
        yield 'leading zero' => ["==1== I refs: 01\n", null];
        yield 'zero' => ["==1== I refs: 0\n", null];
        yield 'negative' => ["==1== I refs: -1\n", null];
        yield 'fraction' => ["==1== I refs: 12.5\n", null];
        yield 'trailing garbage' => ["==1== I refs: 12junk\n", null];
        yield 'overflow' => ['==1== I refs: ' . PHP_INT_MAX . "0\n", null];
        yield 'missing' => ['', null];
        yield 'oversized' => ["==1== I refs: 12\n" . str_repeat('x', CachegrindLog::MAX_BYTES), null];
    }
}
