<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Tests\Unit\Core;

use KaririCode\Devkit\Core\DocumentationPhpDoc;
use KaririCode\Devkit\Core\TextLines;
use KaririCode\Devkit\Documentation\PhpDoc;
use KaririCode\Devkit\Documentation\PhpDocTag;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(DocumentationPhpDoc::class)]
#[CoversClass(PhpDoc::class)]
#[CoversClass(PhpDocTag::class)]
#[CoversClass(TextLines::class)]
final class DocumentationPhpDocTest extends TestCase
{
    #[Test]
    public function readsTheTagsOfEachLineWithTheirWholeText(): void
    {
        $phpDoc = new DocumentationPhpDoc()->read("/**\r\n * \u{c5}land, name@example.org.\r\n *\r\n * @Param string \$text \u{41f}\u{435}\u{440}\u{435}\u{445}\u{432}\u{430}\u{442} \u{5168}\r\n * @internal\r\n * @ 1 @no\r\n */");

        $this->assertEquals([new PhpDocTag('param', "string \$text \u{41f}\u{435}\u{440}\u{435}\u{445}\u{432}\u{430}\u{442} \u{5168}"), new PhpDocTag('internal', '')], $phpDoc->tags);
        $this->assertTrue($phpDoc->internal);
        $this->assertFalse($phpDoc->api);
    }
}
