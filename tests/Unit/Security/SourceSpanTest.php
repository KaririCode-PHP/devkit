<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Security;

use KaririCode\Devkit\Security\SourceSpan;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(SourceSpan::class)]
final class SourceSpanTest extends TestCase
{
    #[Test]
    public function namesTheStartAndTheEnd(): void
    {
        $this->assertSame('2:14-3:53', new SourceSpan(2, 14, 3, 53)->text());
    }
}
