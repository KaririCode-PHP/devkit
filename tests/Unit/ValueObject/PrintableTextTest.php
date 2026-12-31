<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\ValueObject;

use KaririCode\Devkit\ValueObject\PrintableText;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(PrintableText::class)]
#[Group('fail-closed')]
final class PrintableTextTest extends TestCase
{
    #[Test]
    #[DataProvider('identifiers')]
    public function repeatsAShortNameAndReplacesAnyOther(string $name, string $text): void
    {
        $this->assertSame($text, PrintableText::ofIdentifier($name)->text);
    }

    /** @return iterable<string, array{string, string}> */
    public static function identifiers(): iterable
    {
        yield 'a name' => ['KC-PERF-001', 'KC-PERF-001'];
        yield 'every kind of character' => ['a.B_9-c', 'a.B_9-c'];
        yield 'the longest' => [str_repeat('a', 64), str_repeat('a', 64)];
        yield 'a longer one' => [str_repeat('a', 65), '(invalid identifier)'];
        yield 'nothing' => ['', '(invalid identifier)'];
        yield 'a space' => ['two words', '(invalid identifier)'];
        yield 'a line break after it' => ["name\n", '(invalid identifier)'];
        yield 'a line break before it' => ["\nname", '(invalid identifier)'];
    }

    #[Test]
    #[DataProvider('paths')]
    public function repeatsAPrintablePathAndReplacesAnyOther(string $path, string $text): void
    {
        $this->assertSame($text, PrintableText::ofPath($path)->text);
    }

    /** @return iterable<string, array{string, string}> */
    public static function paths(): iterable
    {
        yield 'a path' => ['/tmp/a b/relatório.json', '/tmp/a b/relatório.json'];
        yield 'the longest, by its characters' => [str_repeat('é', 1024), str_repeat('é', 1024)];
        yield 'a longer one' => [str_repeat('a', 1025), '(unprintable path)'];
        yield 'nothing' => ['', '(unprintable path)'];
        yield 'an escape sequence' => ["/tmp/\e[31mred", '(unprintable path)'];
        yield 'a line break after it' => ["/tmp/a\n", '(unprintable path)'];
        yield 'a line break before it' => ["\n/tmp/a", '(unprintable path)'];
        yield 'bytes that are not UTF-8' => ["/tmp/\xff", '(unprintable path)'];
    }
}
