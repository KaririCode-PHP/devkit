<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Documentation;

use KaririCode\Devkit\Documentation\ObjectFormat;
use KaririCode\Devkit\Documentation\ObjectName;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(ObjectName::class)]
final class ObjectNameTest extends TestCase
{
    #[Test]
    public function isTheNameThatGitGivesTheBytesOfAFile(): void
    {
        // `git hash-object` of an empty file and of "hello\n", in a repository of each format.
        $this->assertSame('e69de29bb2d1d6434b8b29ae775ad8c2e48c5391', ObjectName::ofFile('', ObjectFormat::Sha1)->digits);
        $this->assertSame('ce013625030ba8dba906f756967f9e9ca394464a', ObjectName::ofFile("hello\n", ObjectFormat::Sha1)->digits);
        $this->assertSame('473a0f4c3be8a93681a267e3b1e9a7dcda1185436fe141f7749120a303721813', ObjectName::ofFile('', ObjectFormat::Sha256)->digits);
    }

    #[Test]
    public function isReadFromAWholeDigestOnly(): void
    {
        $name = ObjectName::ofFile('', ObjectFormat::Sha1);

        $this->assertTrue(ObjectName::tryFrom($name->digits)?->equals($name));
        $this->assertFalse(ObjectName::tryFrom(str_repeat('0', 64))?->equals($name));
        foreach (['', str_repeat('0', 39), str_repeat('0', 41), strtoupper($name->digits), $name->digits . "\n"] as $text) {
            $this->assertNotInstanceOf(ObjectName::class, ObjectName::tryFrom($text), $text);
        }
    }
}
