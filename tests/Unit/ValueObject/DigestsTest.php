<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\ValueObject;

use KaririCode\Contract\Exception\Configuration;
use KaririCode\Devkit\Exception\InvalidDigestException;
use KaririCode\Devkit\ValueObject\GitRevision;
use KaririCode\Devkit\ValueObject\Sha256;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(GitRevision::class)]
#[CoversClass(InvalidDigestException::class)]
#[CoversClass(Sha256::class)]
final class DigestsTest extends TestCase
{
    private const string EMPTY = 'e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855';

    #[Test]
    public function namesBytesAndFilesByTheirDigest(): void
    {
        $this->assertSame(self::EMPTY, Sha256::of('')->digits);
        $this->assertSame(hash('sha256', 'bytes'), Sha256::of('bytes')->digits);
        $this->assertTrue(Sha256::ofFile(__FILE__)?->matches((string) file_get_contents(__FILE__)));
        $this->assertNotInstanceOf(Sha256::class, Sha256::ofFile(__FILE__ . '.missing'));
    }

    #[Test]
    public function comparesDigestsByTheirDigits(): void
    {
        $this->assertTrue(Sha256::from(self::EMPTY)->equals(Sha256::of('')));
        $this->assertFalse(Sha256::from(self::EMPTY)->equals(Sha256::of(' ')));
        $this->assertTrue(Sha256::of('bytes')->matches('bytes'));
        $this->assertFalse(Sha256::of('bytes')->matches('byte'));
        $this->assertTrue(GitRevision::from(str_repeat('a', 40))->equals(GitRevision::from(str_repeat('a', 40))));
        $this->assertFalse(GitRevision::from(str_repeat('a', 40))->equals(GitRevision::from(str_repeat('a', 64))));
    }

    #[Test]
    public function readsARevisionInEitherDigestOfGit(): void
    {
        $this->assertSame(str_repeat('0a', 20), GitRevision::from(str_repeat('0a', 20))->digits);
        $this->assertSame(self::EMPTY, GitRevision::from(self::EMPTY)->digits);
        $this->assertSame(str_repeat('9f', 20), GitRevision::trySha1(str_repeat('9f', 20))?->digits);
        $this->assertNotInstanceOf(GitRevision::class, GitRevision::trySha1(self::EMPTY));
    }

    #[Test]
    #[DataProvider('textsThatAreNoDigest')]
    public function refusesATextThatIsNoDigest(string $text): void
    {
        $this->assertNotInstanceOf(Sha256::class, Sha256::tryFrom($text));
        $this->assertNotInstanceOf(GitRevision::class, GitRevision::tryFrom($text));
        $this->assertNotInstanceOf(GitRevision::class, GitRevision::trySha1($text));

        foreach ([[Sha256::from(...), 'A SHA-256 digest has 64 lowercase hexadecimal digits.'], [GitRevision::from(...), 'A Git revision has 40 or 64 lowercase hexadecimal digits.']] as [$read, $message]) {
            try {
                $read($text);
                $this->fail('A text that is no digest was read as one.');
            } catch (InvalidDigestException $exception) {
                $this->assertInstanceOf(Configuration::class, $exception);
                $this->assertSame([9869, $message], [$exception->getCode(), $exception->getMessage()]);
            }
        }
    }

    /** @return iterable<string, array{string}> */
    public static function textsThatAreNoDigest(): iterable
    {
        yield 'empty' => [''];
        yield 'a digit short' => [str_repeat('a', 39)];
        yield 'a digit long' => [str_repeat('a', 65)];
        yield 'uppercase digits' => [strtoupper(self::EMPTY)];
        yield 'a line end' => [self::EMPTY . "\n"];
        yield 'a prefix' => ['sha256:' . self::EMPTY];
        yield 'a letter that is no digit' => [str_repeat('g', 64)];
    }
}
