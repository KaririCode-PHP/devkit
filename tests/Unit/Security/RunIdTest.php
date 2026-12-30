<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Security;

use KaririCode\Devkit\Security\RunId;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(RunId::class)]
final class RunIdTest extends TestCase
{
    #[Test]
    public function isAnotherForEveryRunAndReadsBackAsItWas(): void
    {
        $run = RunId::random();

        $this->assertMatchesRegularExpression('/\A[0-9a-f]{32}\z/', $run->digits);
        $this->assertNotSame($run->digits, RunId::random()->digits);
        $this->assertEquals($run, RunId::tryFrom($run->digits));
    }

    #[Test]
    #[DataProvider('textsThatAreNoRunId')]
    public function refusesATextThatIsNoRunId(string $text): void
    {
        $this->assertNotInstanceOf(RunId::class, RunId::tryFrom($text));
    }

    /** @return iterable<string, array{string}> */
    public static function textsThatAreNoRunId(): iterable
    {
        yield 'empty' => [''];
        yield 'a digit short' => [str_repeat('c', 31)];
        yield 'a digit long' => [str_repeat('c', 33)];
        yield 'an uppercase digit' => ['C' . str_repeat('c', 31)];
        yield 'a line end' => [str_repeat('c', 32) . "\n"];
    }
}
